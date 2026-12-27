<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter;

use Db;
use ImageManager as LegacyImageManager;
use Module as LegacyModule;
use PrestaShop\PrestaShop\Adapter\Product\Image\ProductImagePathFactory;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageNotDeletedException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageTypeException;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Class responsible for regenerating images by image type.
 */
class ImageThumbnailsRegenerator
{
    public const WORKER_TIMEOUT_EXIT_CODE = 3;

    private int $maxExecutionTime = 7200;
    private int $startTime = 0;
    private int $workerCount = 1;
    private ?int $workerIndex = null;
    private bool $workersErasePreviousImages = false;

    public function __construct(
        private readonly ProductImageRepository $productImageRepository,
        private readonly ImageFormatConfiguration $imageFormatConfiguration,
        private readonly LanguageRepositoryInterface $langRepository,
        private readonly ConfigurationInterface $configuration,
        private readonly TranslatorInterface $translator,
        #[Autowire('@prestashop.adapter.product.image.product_image_filesystem_path_factory')]
        private readonly ProductImagePathFactory $productImagePathFactory,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug = false,
    ) {
        // Save start time to calculate remaining time and to avoid timeout on long running processes
        $this->startTime = time();
        ini_set('max_execution_time', $this->maxExecutionTime); // ini_set may be disabled, we need the real value
        $this->maxExecutionTime = (int) ini_get('max_execution_time');
    }

    /**
     * Splits product images between $workerCount processes. Without $workerIndex, this process starts the workers,
     * otherwise it only handles the product images of worker $workerIndex.
     */
    public function setWorkers(int $workerCount, ?int $workerIndex = null): void
    {
        $this->workerCount = $workerCount;
        $this->workerIndex = $workerIndex;
        $this->workersErasePreviousImages = false;
    }

    private function delegatesToWorkers(): bool
    {
        return $this->workerCount > 1 && $this->workerIndex === null;
    }

    private function isHandledByThisProcess(int $imageId): bool
    {
        return $this->workerIndex === null || $imageId % $this->workerCount === $this->workerIndex;
    }

    /**
     * Delete previous resized images.
     *
     * @param string $dir
     * @param array $types
     * @param bool $isProduct
     *
     * @return bool
     */
    public function deletePreviousImages(string $dir, array $types, bool $isProduct = false): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        // Prepare regular expression to use when deleting thumbnails
        $regexTypes = [];
        foreach ($types as $type) {
            $regexTypes[] = $type->getName();
        }
        $regexStandard = '/^[0-9]+(|_thumb)\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';
        $regexPlaceholders = '/^([[:lower:]]{2})\-default\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';
        $regexProducts = '/^[0-9]+\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';

        /*
         * Scan all files in the given folder.
         * We do this also in case of products, because it will take care of placeholder thumbnails, hence the second regex.
         */
        if ($this->workerIndex === null) {
            $filesToDelete = scandir($dir, SCANDIR_SORT_NONE);
            foreach ($filesToDelete as $file) {
                if ((preg_match($regexStandard, $file) || preg_match($regexPlaceholders, $file)) && file_exists($dir . $file)) {
                    unlink($dir . $file);
                }
            }
        }

        // Workers delete the thumbnails of their own product images before regenerating them
        if ($isProduct && $this->delegatesToWorkers()) {
            $this->workersErasePreviousImages = true;
        } elseif ($isProduct) {
            // Get all product images in the shop
            $productsImages = $this->productImageRepository->iterateImagesForThumbnailGeneration();
            foreach ($productsImages as $image) {
                if (!$this->isHandledByThisProcess($image->getImageId()->getValue())) {
                    continue;
                }
                // Get path to current image folder, example: /img/p/1/2/3
                $pathToImageFolder = $this->productImagePathFactory->getImageFolder($image->getImageId());
                if (file_exists($pathToImageFolder)) {
                    // Scan all files in the given folder
                    $filesToDelete = scandir($pathToImageFolder, SCANDIR_SORT_NONE);
                    foreach ($filesToDelete as $d) {
                        $pathToThumbnail = $pathToImageFolder . '/' . $d;
                        if (preg_match($regexProducts, $d) && file_exists($pathToThumbnail)) {
                            unlink($pathToThumbnail);
                        }
                    }
                }
            }
        }

        return true;
    }

    /**
     * Regenerate images.
     *
     * @param string $dir
     * @param array $type
     * @param bool $productsImages
     *
     * @return bool|array
     */
    public function regenerateNewImages(string $dir, array $type, bool $productsImages = false): bool|array
    {
        if (!is_dir($dir)) {
            return false;
        }

        $errors = [];

        /*
         * Let's resolve which formats we will use for image generation.
         *
         * In case of .jpg images, the actual format inside is decided by ImageManager.
         */
        $configuredImageFormats = $this->imageFormatConfiguration->getGenerationFormats();

        if (!$productsImages) {
            foreach (scandir($dir, SCANDIR_SORT_NONE) as $originalImageName) {
                /*
                 * Let's find all original image files in this folder.
                 * They are either ID.jpg or ID_thumb.jpg in case of category thumbnails
                 */
                if (preg_match('/^[0-9]*(|_thumb)\.jpg$/', $originalImageName)) {
                    foreach ($type as $imageType) {
                        // Customizable writing dir
                        $newDir = $dir;
                        if (!file_exists($newDir)) {
                            continue;
                        }

                        foreach ($configuredImageFormats as $imageFormat) {
                            $thumbnailName = substr($originalImageName, 0, -4) . '-' . stripslashes($imageType->getName()) . '.' . $imageFormat;
                            // If thumbnail does not exist
                            if (!file_exists($newDir . $thumbnailName)) {
                                // Check if original image exists
                                if (!file_exists($dir . $originalImageName) || !filesize($dir . $originalImageName)) {
                                    $errors[] = $this->translator->trans('Source file does not exist or is empty (%filepath%)', ['%filepath%' => $dir . $originalImageName], 'Admin.Design.Notification');
                                } else {
                                    $error = 0;
                                    $targetWidth = null;
                                    $targetHeight = null;
                                    $sourceWidth = null;
                                    $sourceHeight = null;

                                    if (!LegacyImageManager::resize(
                                        $dir . $originalImageName,
                                        $newDir . $thumbnailName,
                                        (int) $imageType->getWidth(),
                                        (int) $imageType->getHeight(),
                                        $imageFormat,
                                        false,
                                        $error,
                                        $targetWidth,
                                        $targetHeight,
                                        5,
                                        $sourceWidth,
                                        $sourceHeight,
                                        $imageType->getImageFitment()
                                    )) {
                                        $errors[] = $this->translator->trans('Failed to resize image file (%filepath%)', ['%filepath%' => $dir . $originalImageName], 'Admin.Design.Notification');
                                    }
                                }
                            }
                        }

                        // stop 4 seconds before the timeout, just enough time to process the end of the page on a slow server
                        if (time() - $this->startTime > $this->maxExecutionTime - 4) {
                            return ['timeout'];
                        }
                    }
                }
            }
        } elseif ($this->delegatesToWorkers()) {
            return $this->regenerateProductImagesInWorkers($type);
        } else {
            foreach ($this->productImageRepository->iterateImagesForThumbnailGeneration() as $imageForThumbnailGeneration) {
                if (!$this->isHandledByThisProcess($imageForThumbnailGeneration->getImageId()->getValue())) {
                    continue;
                }
                $originalImagePath = $this->productImagePathFactory->getPath(
                    $imageForThumbnailGeneration->getImageId()
                );
                if (file_exists($originalImagePath) && filesize($originalImagePath)) {
                    foreach ($type as $imageType) {
                        foreach ($configuredImageFormats as $imageFormat) {
                            $thumbnailPath = $this->productImagePathFactory->getPathByType(
                                $imageForThumbnailGeneration->getImageId(),
                                $imageType->getName(),
                                $imageFormat
                            );

                            if (!file_exists($thumbnailPath)) {
                                $error = 0;
                                $targetWidth = null;
                                $targetHeight = null;
                                $sourceWidth = null;
                                $sourceHeight = null;

                                if (!LegacyImageManager::resize(
                                    $originalImagePath,
                                    $thumbnailPath,
                                    (int) $imageType->getWidth(),
                                    (int) $imageType->getHeight(),
                                    $imageFormat,
                                    false,
                                    $error,
                                    $targetWidth,
                                    $targetHeight,
                                    5,
                                    $sourceWidth,
                                    $sourceHeight,
                                    $imageType->getImageFitment()
                                )) {
                                    $errors[] = $this->translator->trans(
                                        'Original image is corrupt (%filename%) for product ID %id% or bad permission on folder.',
                                        [
                                            '%filename%' => $originalImagePath,
                                            '%id%' => $imageForThumbnailGeneration->getProductId()->getValue(),
                                        ],
                                        'Admin.Design.Notification'
                                    );
                                }
                            }
                        }
                    }
                } else {
                    $errors[] = $this->translator->trans(
                        'Original image is missing or empty (%filename%) for product ID %id%',
                        [
                            '%filename%' => $originalImagePath,
                            '%id%' => $imageForThumbnailGeneration->getProductId()->getValue(),
                        ],
                        'Admin.Design.Notification'
                    );
                }
                if (time() - $this->startTime > $this->maxExecutionTime - 4) { // stop 4 seconds before the tiemout, just enough time to process the end of the page on a slow server
                    return ['timeout'];
                }
            }
        }

        return $errors;
    }

    /**
     * @return string[]
     */
    private function regenerateProductImagesInWorkers(array $types): array
    {
        if ($types === []) {
            return [];
        }
        $imageTypeId = count($types) === 1 ? (string) reset($types)->getId() : '0';
        $processes = [];
        for ($workerIndex = 0; $workerIndex < $this->workerCount; ++$workerIndex) {
            $process = new Process([
                ...$this->getWorkerCommand(),
                'products',
                $imageTypeId,
                '--worker=' . $workerIndex . '/' . $this->workerCount,
                ...($this->workersErasePreviousImages ? ['--delete'] : []),
            ]);
            $process->setTimeout(null);
            $process->start();
            $processes[] = $process;
        }

        $errors = [];
        foreach ($processes as $process) {
            try {
                $exitCode = $process->wait();
            } catch (ProcessSignaledException $e) {
                // Leaving the loop would stop the workers still running, after they deleted their thumbnails
                $errors[] = $e->getMessage();

                continue;
            }
            if ($exitCode === self::WORKER_TIMEOUT_EXIT_CODE) {
                $errors[] = 'timeout';
            } elseif ($exitCode !== 0) {
                $errors[] = trim($process->getOutput() . $process->getErrorOutput());
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * @return string[] Console command regenerating thumbnails, run by each worker with its own arguments
     */
    protected function getWorkerCommand(): array
    {
        $phpIni = php_ini_loaded_file();

        return [
            (new PhpExecutableFinder())->find(false) ?: PHP_BINARY,
            ...($phpIni ? ['-c', $phpIni] : []),
            '-d',
            'memory_limit=' . ini_get('memory_limit'),
            _PS_ROOT_DIR_ . '/bin/console',
            'prestashop:thumbnails:regenerate',
            '--env=' . $this->environment,
            ...($this->debug ? [] : ['--no-debug']),
        ];
    }

    /* Hook watermark optimization */
    public function regenerateWatermark(string $dir, ?array $formats = null): bool|string
    {
        // Workers apply the watermark to their own product images
        if ($this->delegatesToWorkers()) {
            return true;
        }

        $result = Db::getInstance()->executeS('
		SELECT m.`name` FROM `' . _DB_PREFIX_ . 'module` m
		LEFT JOIN `' . _DB_PREFIX_ . 'hook_module` hm ON hm.`id_module` = m.`id_module`
		LEFT JOIN `' . _DB_PREFIX_ . 'hook` h ON hm.`id_hook` = h.`id_hook`
		WHERE h.`name` = \'actionWatermark\' AND m.`active` = 1');

        if ($result && count($result)) {
            $productsImages = $this->productImageRepository->iterateImagesForThumbnailGeneration();
            foreach ($productsImages as $imageForThumbnailGeneration) {
                if (!$this->isHandledByThisProcess($imageForThumbnailGeneration->getImageId()->getValue())) {
                    continue;
                }
                if (file_exists($this->productImagePathFactory->getPath($imageForThumbnailGeneration->getImageId()))) {
                    foreach ($result as $module) {
                        $moduleInstance = LegacyModule::getInstanceByName($module['name']);
                        if ($moduleInstance && is_callable([$moduleInstance, 'hookActionWatermark'])) {
                            call_user_func(
                                [$moduleInstance, 'hookActionWatermark'],
                                [
                                    'id_image' => $imageForThumbnailGeneration->getImageId()->getValue(),
                                    'id_product' => $imageForThumbnailGeneration->getProductId()->getValue(),
                                    'image_type' => $formats,
                                ]
                            );
                        }

                        if (time() - $this->startTime > $this->maxExecutionTime - 4) { // stop 4 seconds before the tiemout, just enough time to process the end of the page on a slow server
                            return 'timeout';
                        }
                    }
                }
            }
        }

        return true;
    }

    /**
     * Regenerate no-pictures images.
     *
     * @param string $dir
     * @param array $type
     * @param array $languages
     *
     * @return bool
     */
    public function regenerateNoPictureImages(string $dir, array $type, array $languages): bool
    {
        if ($this->workerIndex !== null) {
            return false;
        }

        $defaultLang = $this->langRepository->findOneBy(['id' => (int) $this->configuration->get('PS_LANG_DEFAULT')]);
        $errors = false;

        /*
         * Let's resolve which formats we will use for image generation.
         *
         * In case of .jpg images, the actual format inside is decided by ImageManager.
         */
        $configuredImageFormats = $this->imageFormatConfiguration->getGenerationFormats();

        foreach ($type as $image_type) {
            foreach ($languages as $language) {
                // We get the "no image available" in the folder of the object
                $file = $dir . $language->getIsoCode() . '.jpg';

                if (!file_exists($file)) {
                    // If it doesn't exist, we use an image for default language
                    $file = $dir . $defaultLang->getIsoCode() . '.jpg';

                    if (!file_exists($file)) {
                        // If it doesn't exist, we use a fallback one in the root of img directory
                        $file = _PS_IMG_DIR_ . 'noimageavailable.jpg';
                    }
                }

                foreach ($configuredImageFormats as $imageFormat) {
                    if (!file_exists($dir . $language->getIsoCode() . '-default-' . stripslashes($image_type->getName()) . '.' . $imageFormat)) {
                        $error = 0;
                        $targetWidth = null;
                        $targetHeight = null;
                        $sourceWidth = null;
                        $sourceHeight = null;

                        if (!LegacyImageManager::resize(
                            $file,
                            $dir . $language->getIsoCode() . '-default-' . stripslashes($image_type->getName()) . '.' . $imageFormat,
                            (int) $image_type->getWidth(),
                            (int) $image_type->getHeight(),
                            $imageFormat,
                            false,
                            $error,
                            $targetWidth,
                            $targetHeight,
                            5,
                            $sourceWidth,
                            $sourceHeight,
                            $image_type->getImageFitment()
                        )) {
                            $errors = true;
                        }
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Function aim to delete all images from defined image type
     *
     * @throws ImageTypeException
     */
    public function deleteImagesFromType($imageTypeName, $path): void
    {
        foreach (glob($path . '*', GLOB_BRACE) as $file) {
            if (is_dir($file)) {
                $this->deleteImagesFromType($imageTypeName, $file . '/');
            } else {
                if (
                    preg_match('/\/(\d+|\w{2}-default)-' . $imageTypeName . '\.(jpg|png|webp|avif)$/', $file)
                ) {
                    if (!unlink($file)) {
                        throw new ImageNotDeletedException(sprintf('Unable to delete image "%s"', $file));
                    }
                }
            }
        }
    }
}

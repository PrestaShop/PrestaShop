<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter;

use Db;
use ImageManager as LegacyImageManager;
use Module as LegacyModule;
use PrestaShop\PrestaShop\Adapter\Product\Image\ProductImagePathFactory;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageNotDeletedException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageTypeException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\QueryResult\ProductImageForThumbnailGeneration;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\ValueObject\ImageId;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\ImageType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Provides thumbnail regeneration operations shared by the synchronous
 * and batch regeneration pipelines.
 */
class ImageThumbnailsRegenerator
{
    private int $maxExecutionTime = 7200;
    private int $startTime = 0;

    public function __construct(
        private readonly ProductImageRepository $productImageRepository,
        private readonly ImageFormatConfiguration $imageFormatConfiguration,
        private readonly LanguageRepositoryInterface $langRepository,
        private readonly ConfigurationInterface $configuration,
        private readonly TranslatorInterface $translator,
        #[Autowire('@prestashop.adapter.product.image.product_image_filesystem_path_factory')]
        private readonly ProductImagePathFactory $productImagePathFactory,
    ) {
        // Save start time to calculate remaining time and to avoid timeout on long running processes
        $this->startTime = time();
        ini_set('max_execution_time', $this->maxExecutionTime); // ini_set may be disabled, we need the real value
        $this->maxExecutionTime = (int) ini_get('max_execution_time');
    }

    /**
     * Delete previous resized images.
     *
     * @param ImageType[] $types
     */
    public function deletePreviousImages(string $dir, array $types, bool $isProduct = false): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        // Scan the root for thumbnails and placeholders, including for products.
        foreach ($this->getThumbnailNames($dir, $types) as $file) {
            $this->deleteThumbnail($dir . $file);
        }

        if ($isProduct) {
            foreach ($this->productImageRepository->iterateImagesForThumbnailGeneration() as $image) {
                $this->deleteProductImageThumbnails($image->getImageId(), $types);
            }
        }

        return true;
    }

    /**
     * List thumbnail names matching the selected image types.
     * Root directories may also contain placeholders and category thumbnails.
     *
     * @param ImageType[] $types
     *
     * @return string[]
     */
    public function getThumbnailNames(string $dir, array $types, bool $isProductFolder = false): array
    {
        // Prepare regular expression to use when deleting thumbnails.
        $regexTypes = [];

        foreach ($types as $type) {
            $regexTypes[] = $type->getName();
        }

        $regexStandard = '/^[0-9]+(|_thumb)\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';
        $regexPlaceholders = '/^([[:lower:]]{2})\-default\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';
        $regexProducts = '/^[0-9]+\-(' . implode('|', $regexTypes) . ')(|2x)\.(' . implode('|', ImageFormatConfiguration::SUPPORTED_FORMATS) . ')$/';

        $files = @scandir($dir, SCANDIR_SORT_NONE);

        if ($files === false) {
            throw new ImageNotDeletedException(sprintf('Unable to read image folder "%s"', $dir));
        }

        return array_values(array_filter(
            $files,
            static fn (string $file): bool => $isProductFolder
                ? (bool) preg_match($regexProducts, $file)
                : (bool) (preg_match($regexStandard, $file) || preg_match($regexPlaceholders, $file)),
        ));
    }

    /**
     * A file removed since enumeration is already in the desired state.
     */
    public function deleteThumbnail(string $path): void
    {
        if (!file_exists($path) && !is_link($path)) {
            return;
        }

        if (!@unlink($path)) {
            clearstatcache(true, $path);

            if (file_exists($path) || is_link($path)) {
                throw new ImageNotDeletedException(sprintf('Unable to delete image "%s"', $path));
            }
        }
    }

    /**
     * Delete thumbnails in one product image folder, without visiting orphan folders.
     *
     * @param ImageType[] $types
     */
    public function deleteProductImageThumbnails(ImageId $imageId, array $types): void
    {
        // Get path to current image folder, example: /img/p/1/2/3.
        $pathToImageFolder = $this->productImagePathFactory->getImageFolder($imageId);

        if (file_exists($pathToImageFolder)) {
            foreach ($this->getThumbnailNames($pathToImageFolder, $types, true) as $file) {
                $this->deleteThumbnail($pathToImageFolder . '/' . $file);
            }
        }
    }

    /**
     * @return string[]
     */
    public function getOriginalImageNames(string $dir): array
    {
        $files = @scandir($dir, SCANDIR_SORT_NONE);

        if ($files === false) {
            throw new RegenerateThumbnailsWriteException(sprintf('Unable to read image folder "%s"', $dir));
        }

        // Originals are ID.jpg or ID_thumb.jpg in case of category thumbnails.
        return array_values(array_filter(
            $files,
            static fn (string $file): bool => (bool) preg_match('/^[0-9]*(|_thumb)\.jpg$/', $file),
        ));
    }

    /**
     * Regenerate images.
     *
     * @param ImageType[] $type
     *
     * @return false|string[] false for a missing directory; otherwise errors (empty on success), or ['timeout']
     */
    public function regenerateNewImages(string $dir, array $type, bool $productsImages = false): bool|array
    {
        if (!is_dir($dir)) {
            return false;
        }

        $errors = [];
        $configuredImageFormats = $this->imageFormatConfiguration->getGenerationFormats();

        if (!$productsImages) {
            foreach ($this->getOriginalImageNames($dir) as $originalImageName) {
                $imageErrors = $this->regenerateImage($dir, $originalImageName, $type, true, $configuredImageFormats);

                if (in_array('timeout', $imageErrors, true)) {
                    return ['timeout'];
                }

                foreach ($imageErrors as $error) {
                    $errors[] = $error;
                }
            }
        } else {
            foreach ($this->productImageRepository->iterateImagesForThumbnailGeneration() as $image) {
                foreach ($this->regenerateProductImage($image, $type, $configuredImageFormats) as $error) {
                    $errors[] = $error;
                }

                // Stop 4 seconds before the timeout, as in the synchronous process.
                if (time() - $this->startTime > $this->maxExecutionTime - 4) {
                    return ['timeout'];
                }
            }
        }

        return $errors;
    }

    /**
     * Regenerate missing thumbnails for all selected types and formats of one non-product source.
     * When enabled, this primitive checks the synchronous timeout after each type.
     *
     * @param ImageType[] $types
     * @param string[]|null $configuredImageFormats
     *
     * @return string[] errors (empty on success), or ['timeout'] when the check expires
     */
    public function regenerateImage(
        string $dir,
        string $originalImageName,
        array $types,
        bool $checkExecutionTime = false,
        ?array $configuredImageFormats = null,
    ): array {
        // The complete synchronous path keeps its historical skip behavior.
        if (!$checkExecutionTime) {
            clearstatcache(true, $dir);

            if (!is_dir($dir)) {
                throw new RegenerateThumbnailsWriteException(sprintf('Missing image directory "%s".', $dir));
            }
        }

        $errors = [];
        $configuredImageFormats ??= $this->imageFormatConfiguration->getGenerationFormats();

        foreach ($types as $imageType) {
            if (!file_exists($dir)) {
                continue;
            }

            foreach ($configuredImageFormats as $imageFormat) {
                $thumbnailName = substr($originalImageName, 0, -4)
                    . '-' . stripslashes($imageType->getName()) . '.' . $imageFormat;

                if (!file_exists($dir . $thumbnailName)) {
                    if (!file_exists($dir . $originalImageName) || !filesize($dir . $originalImageName)) {
                        $errors[] = $this->translator->trans(
                            'Source file does not exist or is empty (%filepath%)',
                            ['%filepath%' => $dir . $originalImageName],
                            'Admin.Design.Notification'
                        );
                    } elseif (!$this->resizeImage($dir . $originalImageName, $dir . $thumbnailName, $imageType, $imageFormat)) {
                        $errors[] = $this->translator->trans(
                            'Failed to resize image file (%filepath%)',
                            ['%filepath%' => $dir . $originalImageName],
                            'Admin.Design.Notification'
                        );
                    }
                }
            }

            if ($checkExecutionTime && time() - $this->startTime > $this->maxExecutionTime - 4) {
                return ['timeout'];
            }
        }

        return $errors;
    }

    /**
     * Regenerate missing thumbnails for all selected types and formats of one product image.
     *
     * @param ImageType[] $types
     * @param string[]|null $configuredImageFormats
     *
     * @return string[]
     */
    public function regenerateProductImage(
        ProductImageForThumbnailGeneration $image,
        array $types,
        ?array $configuredImageFormats = null,
    ): array {
        $errors = [];
        $configuredImageFormats ??= $this->imageFormatConfiguration->getGenerationFormats();
        $originalImagePath = $this->productImagePathFactory->getPath($image->getImageId());

        if (!file_exists($originalImagePath) || !filesize($originalImagePath)) {
            $errors[] = $this->translator->trans(
                'Original image is missing or empty (%filename%) for product ID %id%',
                [
                    '%filename%' => $originalImagePath,
                    '%id%' => $image->getProductId()->getValue(),
                ],
                'Admin.Design.Notification'
            );

            return $errors;
        }

        foreach ($types as $imageType) {
            foreach ($configuredImageFormats as $imageFormat) {
                $thumbnailPath = $this->productImagePathFactory->getPathByType(
                    $image->getImageId(),
                    $imageType->getName(),
                    $imageFormat
                );

                if (
                    !file_exists($thumbnailPath)
                    && !$this->resizeImage($originalImagePath, $thumbnailPath, $imageType, $imageFormat)
                ) {
                    $errors[] = $this->translator->trans(
                        'Original image is corrupt (%filename%) for product ID %id% or bad permission on folder.',
                        [
                            '%filename%' => $originalImagePath,
                            '%id%' => $image->getProductId()->getValue(),
                        ],
                        'Admin.Design.Notification'
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * Preserve module selection and duplicate rows from the existing watermark query.
     *
     * @return array<array{name: string}>
     */
    public function getWatermarkModules(): array
    {
        return Db::getInstance()->executeS('
        SELECT m.`name` FROM `' . _DB_PREFIX_ . 'module` m
        LEFT JOIN `' . _DB_PREFIX_ . 'hook_module` hm ON hm.`id_module` = m.`id_module`
        LEFT JOIN `' . _DB_PREFIX_ . 'hook` h ON hm.`id_hook` = h.`id_hook`
        WHERE h.`name` = \'actionWatermark\' AND m.`active` = 1') ?: [];
    }

    /**
     * @param ImageType[]|null $formats image types passed to watermark modules, not file extensions
     *
     * @return true|'timeout'
     */
    public function regenerateWatermark(string $dir, ?array $formats = null): bool|string
    {
        $modules = $this->getWatermarkModules();

        if ($modules) {
            foreach ($this->productImageRepository->iterateImagesForThumbnailGeneration() as $image) {
                if ($this->regenerateImageWatermark($image, $modules, $formats, true) === 'timeout') {
                    return 'timeout';
                }
            }
        }

        return true;
    }

    /**
     * Apply all watermark modules for an image in their existing invocation order.
     * When enabled, this primitive checks the synchronous timeout after each module.
     *
     * @param array<array{name: string}> $modules
     * @param ImageType[]|null $formats image types passed to modules, not file extensions
     *
     * @return true|'timeout'
     */
    public function regenerateImageWatermark(
        ProductImageForThumbnailGeneration $image,
        array $modules,
        ?array $formats = null,
        bool $checkExecutionTime = false,
    ): bool|string {
        if (!file_exists($this->productImagePathFactory->getPath($image->getImageId()))) {
            return true;
        }

        // Preserve the legacy direct module invocation rather than dispatching the hook.
        foreach ($modules as $module) {
            $moduleInstance = LegacyModule::getInstanceByName($module['name']);

            if ($moduleInstance && is_callable([$moduleInstance, 'hookActionWatermark'])) {
                call_user_func(
                    [$moduleInstance, 'hookActionWatermark'],
                    [
                        'id_image' => $image->getImageId()->getValue(),
                        'id_product' => $image->getProductId()->getValue(),
                        'image_type' => $formats,
                    ]
                );
            }

            if ($checkExecutionTime && time() - $this->startTime > $this->maxExecutionTime - 4) {
                return 'timeout';
            }
        }

        return true;
    }

    /**
     * Regenerate no-picture images. Returns true if any placeholder has a write error.
     *
     * @param ImageType[] $type
     * @param LanguageInterface[] $languages
     */
    public function regenerateNoPictureImages(string $dir, array $type, array $languages): bool
    {
        $defaultLang = $this->langRepository->findOneBy(['id' => (int) $this->configuration->get('PS_LANG_DEFAULT')]);
        $configuredImageFormats = $this->imageFormatConfiguration->getGenerationFormats();
        $errors = false;

        foreach ($type as $imageType) {
            foreach ($languages as $language) {
                if ($this->regenerateNoPictureImage($dir, $imageType, $language, $defaultLang, $configuredImageFormats)) {
                    $errors = true;
                }
            }
        }

        return $errors;
    }

    /**
     * Regenerate one type/language placeholder. Returns true on a write error.
     *
     * @param string[]|null $configuredImageFormats
     */
    public function regenerateNoPictureImage(
        string $dir,
        ImageType $imageType,
        LanguageInterface $language,
        ?LanguageInterface $defaultLanguage = null,
        ?array $configuredImageFormats = null,
    ): bool {
        $configuredImageFormats ??= $this->imageFormatConfiguration->getGenerationFormats();
        $defaultLanguage ??= $this->langRepository->findOneBy(['id' => (int) $this->configuration->get('PS_LANG_DEFAULT')]);

        // Use the language image, then the default language, then the root fallback.
        $file = $dir . $language->getIsoCode() . '.jpg';

        if (!file_exists($file)) {
            $file = $dir . $defaultLanguage->getIsoCode() . '.jpg';

            if (!file_exists($file)) {
                $file = _PS_IMG_DIR_ . 'noimageavailable.jpg';
            }
        }

        $errors = false;

        foreach ($configuredImageFormats as $imageFormat) {
            $destination = $dir . $language->getIsoCode() . '-default-' . stripslashes($imageType->getName()) . '.' . $imageFormat;

            if (!file_exists($destination) && !$this->resizeImage($file, $destination, $imageType, $imageFormat)) {
                $errors = true;
            }
        }

        return $errors;
    }

    /**
     * Keep the legacy encoder, fitment and resize hook shared by all entry points.
     */
    private function resizeImage(string $source, string $destination, ImageType $type, string $format): bool
    {
        $error = 0;
        $targetWidth = null;
        $targetHeight = null;
        $sourceWidth = null;
        $sourceHeight = null;

        return LegacyImageManager::resize(
            $source,
            $destination,
            (int) $type->getWidth(),
            (int) $type->getHeight(),
            $format,
            false,
            $error,
            $targetWidth,
            $targetHeight,
            5,
            $sourceWidth,
            $sourceHeight,
            $type->getImageFitment()
        );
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

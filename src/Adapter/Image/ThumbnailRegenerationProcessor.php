<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Image;

use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageTypeException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ImageDomain;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject\ImageTypeId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\ImageType;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Orchestrates thumbnail regeneration across image domains and phases.
 * Each request processes at most one phase and persists scalar checkpoints
 * and immutable work lists for subsequent requests.
 * The complete synchronous pipeline stays separate.
 */
final class ThumbnailRegenerationProcessor
{
    private const BATCH_SECONDS = 5.0;
    private const MAX_ERROR_LENGTH = 1024;
    private const CONFIGURATION_KEYS = [
        'PS_IMAGE_FORMAT',
        'PS_IMAGE_QUALITY',
        'PS_PNG_QUALITY',
        'PS_JPEG_QUALITY',
        'PS_WEBP_QUALITY',
        'PS_AVIF_QUALITY',
        'PS_IMAGE_GENERATION_METHOD',
        'PS_LANG_DEFAULT',
    ];

    public function __construct(
        private readonly ThumbnailRegenerationStorage $storage,
        private readonly ImageThumbnailsRegenerator $regenerator,
        private readonly ProductImageRepository $productImageRepository,
        private readonly ImageTypeRepository $imageTypeRepository,
        private readonly LanguageRepositoryInterface $languageRepository,
        private readonly ShopConfigurationInterface $configuration,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Reserve a run and capture the selected domains and effective configuration
     * fingerprint without modifying images.
     */
    public function start(
        string $requestId,
        int $employeeId,
        string $image,
        int $imageTypeId,
        bool $erasePreviousImages,
        ShopConstraint $shopConstraint,
        int $shopId,
    ): array {
        $domain = ImageDomain::from($image);

        if ($imageTypeId > 0) {
            $imageTypeId = (new ImageTypeId($imageTypeId))->getValue();
        }

        $domains = array_values(array_filter(
            ImageDomain::getDomainsWithThumbnails(),
            static fn (ImageDomain $candidate): bool => $domain === ImageDomain::ALL || $domain === $candidate,
        ));

        $lock = $this->storage->acquire();

        try {
            $selection = [
                'domains' => array_column($domains, 'value'),
                'imageTypeId' => $imageTypeId,
                'erasePreviousImages' => $erasePreviousImages,
            ];
            $selection['fingerprint'] = $this->loadConfiguration($selection, $shopConstraint)['fingerprint'];

            $state = $this->storage->start($requestId, $employeeId, $this->shopContext($shopConstraint, $shopId), $selection);

            return $this->response($state);
        } finally {
            $lock->release();
        }
    }

    /**
     * Process the next batch using the persisted domain, phase and cursor.
     * Completed duplicate requests return their stored result without repeating image operations.
     */
    public function runBatch(
        string $runId,
        int $employeeId,
        int $sequence,
        int $limit,
        ShopConstraint $shopConstraint,
        int $shopId,
    ): array {
        $startedAt = hrtime(true);
        $lock = $this->storage->acquire();

        try {
            $state = $this->storage->beginBatch($runId, $employeeId, $this->shopContext($shopConstraint, $shopId), $sequence);

            if (!$state['inProgress']) {
                return $this->response($state);
            }

            $progress = $state['progress'] ?: $this->initialProgress();
            $batchCount = 0;
            $phaseFinished = false;
            $status = 'running';
            $errors = [];
            $errorCode = 0;
            $reportedProgress = $progress;

            try {
                $configuration = $this->loadConfiguration($state['selection'], $shopConstraint);

                if ($configuration['fingerprint'] !== $state['selection']['fingerprint']) {
                    throw new RegenerateThumbnailsException('The thumbnail configuration has changed.', RegenerateThumbnailsException::CONTEXT_CHANGED);
                }

                // The persisted progress determines the domain and phase, not the client request.
                $domain = ImageDomain::from($state['selection']['domains'][$progress['domainIndex']]);
                $types = $configuration['types'][$domain->value];

                if ($progress['phase'] === 'prepare') {
                    $this->prepare($progress, $domain, $types, $state['selection']['erasePreviousImages']);
                    $phaseFinished = true;
                } else {
                    $phaseFinished = $this->processPhase(
                        $progress,
                        $domain,
                        $types,
                        $configuration['languages'],
                        (int) $configuration['fingerprint']['configuration']['PS_LANG_DEFAULT'],
                        max(1, min(100, $limit)),
                        $startedAt,
                        $batchCount,
                    );
                }

                // Keep the processed checkpoint for domain/phase; advance() may reset
                // progress for the next domain, reported separately as nextDomain/nextPhase.
                $reportedProgress = $progress;

                if ($phaseFinished) {
                    if ($progress['phase'] === 'generate' && isset($progress['generationError'])) {
                        throw new RegenerateThumbnailsWriteException($progress['generationError']);
                    }

                    $status = $this->advance($progress, $state['selection'], $configuration['languages']) ? 'finished' : 'running';
                }
            } catch (RegenerateThumbnailsException|ImageTypeException $e) {
                $status = 'failed';
                $errors = [$e->getMessage()];
                $errorCode = $e->getCode();
                $reportedProgress = $progress;
            }

            $state['status'] = $status;
            $result = $this->result($state, $reportedProgress, $batchCount, (hrtime(true) - $startedAt) / 1e6, $phaseFinished);
            $result['errors'] = $errors;
            $result['errorCode'] = $errorCode;
            $result['nextDomain'] = $state['selection']['domains'][$progress['domainIndex']];
            $result['nextPhase'] = $progress['phase'];

            // A failed checkpoint must propagate, leaving the persisted marker uncertain.
            $this->storage->completeBatch($runId, $employeeId, $sequence, $progress, $result, $status);

            return $result;
        } finally {
            $lock->release();
        }
    }

    public function cancel(string $runId, int $employeeId): array
    {
        $lock = $this->storage->acquire();

        try {
            $state = $this->storage->cancel($runId, $employeeId);

            return $this->response($state);
        } finally {
            $lock->release();
        }
    }

    /**
     * prepare() adds domain totals and modules; cursor is a list offset or product image ID.
     *
     * @return array{
     *     domainIndex: int, phase: string, cursor: int, processed: int, total: int,
     *     maximumId?: int, imageCount?: int, thumbnailCount?: int, modules?: array<array{name: string}>,
     *     generationError?: string
     * }
     */
    private function initialProgress(): array
    {
        return ['domainIndex' => 0, 'phase' => 'prepare', 'cursor' => 0, 'processed' => 0, 'total' => 0];
    }

    /**
     * Prepare the work lists and counters for the current domain.
     * Product images use bounded database queries instead of a complete image list.
     *
     * @param ImageType[] $types
     */
    private function prepare(array &$progress, ImageDomain $domain, array $types, bool $erase): void
    {
        $directory = $domain->getDirectory();

        if (!is_dir($directory)) {
            throw new RegenerateThumbnailsWriteException(sprintf('Missing image directory "%s".', $directory));
        }

        $originals = $domain->isProduct() ? [] : $this->regenerator->getOriginalImageNames($directory);
        $thumbnails = $erase ? $this->regenerator->getThumbnailNames($directory, $types) : [];

        $this->storage->storeLists($originals, $thumbnails);

        $bounds = $domain->isProduct()
            ? $this->productImageRepository->getThumbnailGenerationBounds()
            : ['maximumId' => 0, 'count' => count($originals)];

        $progress['maximumId'] = $bounds['maximumId'];
        $progress['imageCount'] = $bounds['count'];
        $progress['thumbnailCount'] = count($thumbnails);
        $progress['modules'] = [];
    }

    /**
     * Process available units of the current phase within the batch limits.
     * Returns whether the current phase has been exhausted.
     *
     * @param ImageType[] $types
     * @param LanguageInterface[] $languages
     */
    private function processPhase(
        array &$progress,
        ImageDomain $domain,
        array $types,
        array $languages,
        int $defaultLanguageId,
        int $limit,
        int $startedAt,
        int &$batchCount,
    ): bool {
        $phase = $progress['phase'];
        $directory = $domain->getDirectory();
        clearstatcache(true, $directory);

        if (!is_dir($directory)) {
            throw new RegenerateThumbnailsWriteException(sprintf('Missing image directory "%s".', $directory));
        }

        // Require both lists even for SQL phases: loss of state is never a rescan.
        $lists = $this->storage->loadLists();

        if ($phase === 'watermark' && $this->regenerator->getWatermarkModules() !== $progress['modules']) {
            throw new RegenerateThumbnailsException('The watermark modules have changed.', RegenerateThumbnailsException::CONTEXT_CHANGED);
        }

        $productPhase = $this->isProductPhase($domain, $phase);
        $images = $productPhase
            ? $this->productImageRepository->getImagesForThumbnailGeneration($progress['cursor'], $progress['maximumId'], $limit)
            : [];
        $names = $phase === 'delete_root' ? $lists['thumbnails'] : $lists['originals'];
        $available = match (true) {
            $productPhase => count($images),
            $phase === 'placeholders' => count($types) * count($languages) - $progress['cursor'],
            default => count($names) - $progress['cursor'],
        };
        $defaultLanguage = $phase === 'placeholders' && $available > 0
            ? $this->languageRepository->findOneBy(['id' => $defaultLanguageId])
            : null;

        // Process at least one available unit; an image or hook may exceed the budget.
        while ($batchCount < min($limit, $available)) {
            if ($batchCount > 0 && (hrtime(true) - $startedAt) / 1e9 >= self::BATCH_SECONDS) {
                break;
            }

            $errors = [];

            if ($productPhase) {
                $image = $images[$batchCount];

                if ($phase === 'delete_products') {
                    $this->regenerator->deleteProductImageThumbnails($image->getImageId(), $types);
                } elseif ($phase === 'generate') {
                    $errors = $this->regenerator->regenerateProductImage($image, $types);
                } else {
                    $this->regenerator->regenerateImageWatermark($image, $progress['modules'], $types);
                }

                $cursor = $image->getImageId()->getValue();
            } elseif ($phase === 'delete_root') {
                $this->regenerator->deleteThumbnail($directory . $names[$progress['cursor']]);
                $cursor = $progress['cursor'] + 1;
            } elseif ($phase === 'generate') {
                $errors = $this->regenerator->regenerateImage($directory, $names[$progress['cursor']], $types);
                $cursor = $progress['cursor'] + 1;
            } else {
                // Flatten type/language pairs with languages varying fastest.
                $type = $types[intdiv($progress['cursor'], count($languages))];
                $language = $languages[$progress['cursor'] % count($languages)];

                if ($this->regenerator->regenerateNoPictureImage($directory, $type, $language, $defaultLanguage)) {
                    $this->throwWriteError($domain);
                }

                $cursor = $progress['cursor'] + 1;
            }

            if ($errors !== []) {
                // Retain one bounded diagnostic across batches, then fail before advancing the phase.
                $progress['generationError'] ??= mb_substr($errors[0], 0, self::MAX_ERROR_LENGTH, 'UTF-8');
            }

            $progress['cursor'] = $cursor;
            ++$progress['processed'];
            ++$batchCount;
        }

        // SQL totals are estimates. Only exhaustion (possibly next request) ends a phase.
        return $productPhase
            ? $batchCount === $available && $available < $limit
            : $progress['cursor'] >= $progress['total'];
    }

    private function isProductPhase(ImageDomain $domain, string $phase): bool
    {
        return $domain->isProduct() && in_array($phase, ['delete_products', 'generate', 'watermark'], true);
    }

    /**
     * Advance only after the current phase has completely finished.
     * Select the next applicable phase or domain and reset its cursor and counters.
     * Returns true when all selected domains have been processed.
     *
     * @param LanguageInterface[] $languages
     */
    private function advance(array &$progress, array $selection, array $languages): bool
    {
        $domain = ImageDomain::from($selection['domains'][$progress['domainIndex']]);
        $phases = ['prepare'];

        if ($selection['erasePreviousImages']) {
            $phases[] = 'delete_root';
            if ($domain->isProduct()) {
                $phases[] = 'delete_products';
            }
        }

        $phases[] = 'generate';

        if ($domain->isProduct()) {
            $phases[] = 'watermark';
        }

        $phases[] = 'placeholders';

        $next = array_search($progress['phase'], $phases, true) + 1;

        while ($next < count($phases)) {
            $phase = $phases[$next++];

            if ($phase === 'watermark') {
                $progress['modules'] = $this->regenerator->getWatermarkModules();

                if ($progress['modules'] === []) {
                    continue;
                }
            }

            $total = match ($phase) {
                'delete_root' => $progress['thumbnailCount'],
                'placeholders' => count($selection['fingerprint']['types'][$domain->value]) * count($languages),
                default => $progress['imageCount'],
            };

            if ($total === 0 && !$this->isProductPhase($domain, $phase)) {
                continue;
            }

            $progress['phase'] = $phase;
            $progress['cursor'] = 0;
            $progress['processed'] = 0;
            $progress['total'] = $total;

            return false;
        }

        if ($progress['domainIndex'] + 1 === count($selection['domains'])) {
            return true;
        }

        // Discard the completed domain's lists before preparing the next domain.
        $this->storage->clearLists();
        $domainIndex = $progress['domainIndex'] + 1;
        $progress = $this->initialProgress();
        $progress['domainIndex'] = $domainIndex;

        return false;
    }

    private function shopContext(ShopConstraint $constraint, int $shopId): array
    {
        return [
            'shopId' => $shopId,
            'constraintShopId' => $constraint->getShopId()?->getValue(),
            'constraintGroupId' => $constraint->getShopGroupId()?->getValue(),
            'strict' => $constraint->isStrict(),
        ];
    }

    /**
     * Load effective core settings without serializing entities or module configuration.
     *
     * @param array{domains: string[], imageTypeId: int, erasePreviousImages: bool, fingerprint?: array} $selection
     *
     * @return array{fingerprint: array, types: array<string, ImageType[]>, languages: LanguageInterface[]}
     */
    private function loadConfiguration(array $selection, ShopConstraint $constraint): array
    {
        $fingerprint = ['configuration' => [], 'types' => [], 'typeOrder' => [], 'languages' => []];

        foreach (self::CONFIGURATION_KEYS as $key) {
            $fingerprint['configuration'][$key] = $this->configuration->get($key, null, $constraint);
        }

        $types = [];

        foreach ($selection['domains'] as $domain) {
            $criteria = [$domain => 1];

            if ($selection['imageTypeId'] > 0) {
                $criteria['id'] = $selection['imageTypeId'];
            }

            $types[$domain] = $this->imageTypeRepository->findBy($criteria);
            $metadata = [];

            foreach ($types[$domain] as $type) {
                $metadata[$type->getId()] = [
                    $type->getId(), $type->getName(), $type->getWidth(), $type->getHeight(), $type->getImageFitment(),
                    $type->isProducts(), $type->isCategories(), $type->isManufacturers(), $type->isSuppliers(), $type->isStores(),
                ];
            }

            ksort($metadata);
            $fingerprint['types'][$domain] = $metadata;
            $fingerprint['typeOrder'][$domain] = array_map(static fn (ImageType $type): int => $type->getId(), $types[$domain]);
        }

        $languages = $this->languageRepository->findAll();

        foreach ($languages as $language) {
            $fingerprint['languages'][$language->getId()] = $language->getIsoCode();
        }

        ksort($fingerprint['languages']);

        // Stabilize cursor order across requests without changing the type/module order.
        usort($languages, static fn (LanguageInterface $a, LanguageInterface $b): int => $a->getId() <=> $b->getId());

        return ['fingerprint' => $fingerprint, 'types' => $types, 'languages' => $languages];
    }

    /**
     * runBatch() sets nextDomain/nextPhase from the cursor after advance().
     *
     * @return array{
     *     runId: string, sequence: int, status: string, domain: string, phase: string,
     *     processed: int, total: int, batchCount: int, durationMs: float, phaseFinished: bool,
     *     nextDomain: string, nextPhase: string, errorCode: int, errors: string[]
     * }
     */
    private function result(array $state, array $progress, int $batchCount, float $durationMs, bool $phaseFinished): array
    {
        return [
            'runId' => $state['runId'],
            'sequence' => $state['sequence'],
            'status' => $state['status'],
            'domain' => $state['selection']['domains'][$progress['domainIndex']],
            'phase' => $progress['phase'],
            'processed' => $progress['processed'],
            'total' => $progress['total'],
            'batchCount' => $batchCount,
            'durationMs' => $durationMs,
            'phaseFinished' => $phaseFinished,
            'nextDomain' => $state['selection']['domains'][$progress['domainIndex']],
            'nextPhase' => $progress['phase'],
            'errorCode' => 0,
            'errors' => [],
        ];
    }

    private function response(array $state): array
    {
        return array_merge(
            $this->result($state, $state['progress'] ?: $this->initialProgress(), 0, 0.0, false),
            $state['result'],
            ['runId' => $state['runId'], 'sequence' => $state['sequence'], 'status' => $state['status']],
        );
    }

    private function throwWriteError(ImageDomain $domain): never
    {
        throw new RegenerateThumbnailsWriteException($this->translator->trans(
            'Cannot write images for this type: %1$s. Please check the %2$s folder\'s writing permissions.',
            [$domain->value, $domain->getDirectory()],
            'Admin.Design.Notification',
        ));
    }
}

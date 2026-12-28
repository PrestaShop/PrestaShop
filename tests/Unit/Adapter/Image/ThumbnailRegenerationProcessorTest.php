<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ImageDomain;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\QueryResult\ProductImageForThumbnailGeneration;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\ValueObject\ImageId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\ImageType;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Translation\TranslatorInterface;

class ThumbnailRegenerationProcessorTest extends TestCase
{
    private ThumbnailRegenerationProcessor $processor;
    private ImageThumbnailsRegenerator&MockObject $regenerator;
    private ProductImageRepository&MockObject $images;
    private ImageTypeRepository&MockObject $types;
    private LanguageRepositoryInterface&MockObject $languages;
    private ArrayAdapter $cache;
    private string $format;

    protected function setUp(): void
    {
        $this->format = 'jpg';
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->method('get')->willReturnCallback(fn (string $key): mixed => match ($key) {
            'PS_IMAGE_FORMAT' => $this->format,
            'PS_LANG_DEFAULT' => 1,
            default => null,
        });
        $this->regenerator = $this->createMock(ImageThumbnailsRegenerator::class);
        $this->images = $this->createMock(ProductImageRepository::class);
        $this->types = $this->createMock(ImageTypeRepository::class);
        $this->languages = $this->createMock(LanguageRepositoryInterface::class);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $this->cache = new ArrayAdapter();
        $this->processor = new ThumbnailRegenerationProcessor(
            new ThumbnailRegenerationStorage($this->cache, new LockFactory(new InMemoryStore())),
            $this->regenerator,
            $this->images,
            $this->types,
            $this->languages,
            $configuration,
            $translator,
        );
    }

    public function testFilesAreDeletedBeforeGenerationAndCompletedBatchIsNotReplayed(): void
    {
        $type = $this->createMock(ImageType::class);
        $type->method('getId')->willReturn(1);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $language->method('getIsoCode')->willReturn('en');
        $secondLanguage = $this->createMock(LanguageInterface::class);
        $secondLanguage->method('getId')->willReturn(2);
        $secondLanguage->method('getIsoCode')->willReturn('it');
        $this->types->method('findBy')->willReturn([$type]);
        $this->languages->method('findAll')->willReturn([$language, $secondLanguage]);
        $this->languages->expects(self::once())->method('findOneBy')->with(['id' => 1])->willReturn($language);
        $this->regenerator->expects(self::once())->method('getOriginalImageNames')->willReturn(['1.jpg', '1_thumb.jpg']);
        $this->regenerator->expects(self::once())->method('getThumbnailNames')->willReturn(['1-small.jpg', '2-small.webp']);

        $events = [];
        $this->regenerator->method('deleteThumbnail')->willReturnCallback(static function (string $path) use (&$events): void {
            $events[] = 'delete:' . basename($path);
        });
        $this->regenerator->method('regenerateImage')->willReturnCallback(static function (string $directory, string $name, array $types) use (&$events, $type): array {
            self::assertSame([$type], $types);
            $events[] = 'generate:' . $name;

            return [];
        });
        $placeholderLanguages = [];
        $this->regenerator->expects(self::exactly(2))->method('regenerateNoPictureImage')
            ->willReturnCallback(static function (string $directory, ImageType $actualType, LanguageInterface $actualLanguage, LanguageInterface $defaultLanguage) use (&$events, &$placeholderLanguages, $type, $language): bool {
                self::assertSame($type, $actualType);
                self::assertSame($language, $defaultLanguage);
                $placeholderLanguages[] = $actualLanguage;
                $events[] = 'placeholder';

                return false;
            });

        $run = $this->processor->start('files', 1, 'categories', 0, true, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1); // Preparation only.
        self::assertSame([], $events);
        $firstDeletion = $this->processor->runBatch($run['runId'], 1, 2, 0, ShopConstraint::allShops(), 1);
        self::assertSame(1, $firstDeletion['batchCount']);
        self::assertSame(1, $firstDeletion['processed']);
        self::assertFalse($firstDeletion['phaseFinished']);
        self::assertSame($firstDeletion, $this->batch($run['runId'], 2));
        for ($sequence = 3; $sequence <= 6; ++$sequence) {
            $result = $this->processor->runBatch($run['runId'], 1, $sequence, $sequence === 6 ? 2 : 1, ShopConstraint::allShops(), 1);
        }

        self::assertSame('finished', $result['status']);
        self::assertSame([$language, $secondLanguage], $placeholderLanguages);
        self::assertSame(['delete:1-small.jpg', 'delete:2-small.webp', 'generate:1.jpg', 'generate:1_thumb.jpg', 'placeholder', 'placeholder'], $events);
    }

    public function testProductKeysetFinishesByExhaustionAndWatermarksEvenWithoutTypes(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        // The estimate can exceed the remaining rows after an external deletion.
        $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 7, 'count' => 3]);
        $this->images->method('getImagesForThumbnailGeneration')->willReturnCallback(static function (int $last, int $maximum, int $limit): array {
            self::assertSame(7, $maximum);
            $ids = array_slice(array_values(array_filter([2, 7, 9], static fn (int $id): bool => $id > $last && $id <= $maximum)), 0, $limit);

            return array_map(static fn (int $id): ProductImageForThumbnailGeneration => new ProductImageForThumbnailGeneration(new ImageId($id), new ProductId(1)), $ids);
        });
        $modules = [['name' => 'watermark'], ['name' => 'watermark']];
        $this->regenerator->method('getWatermarkModules')->willReturn($modules);
        $events = [];
        $this->regenerator->method('deleteProductImageThumbnails')->willReturnCallback(static function (ImageId $id) use (&$events): void {
            $events[] = 'delete:' . $id->getValue();
        });
        $this->regenerator->method('regenerateProductImage')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image) use (&$events): array {
            $events[] = 'generate:' . $image->getImageId()->getValue();

            return [];
        });
        $this->regenerator->method('regenerateImageWatermark')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image, array $actualModules, array $types) use (&$events, $modules): bool {
            self::assertSame($modules, $actualModules);
            self::assertSame([], $types);
            $events[] = 'watermark:' . $image->getImageId()->getValue();

            return true;
        });
        $run = $this->processor->start('products', 1, 'products', 0, true, ShopConstraint::allShops(), 1);
        for ($sequence = 1; $sequence <= 12; ++$sequence) {
            $result = $this->batch($run['runId'], $sequence);
            if ($result['status'] !== 'running') {
                break;
            }
        }

        self::assertSame('finished', $result['status']);
        self::assertSame(['delete:2', 'delete:7', 'generate:2', 'generate:7', 'watermark:2', 'watermark:7'], $events);
    }

    public function testChangedConfigurationStopsBeforeImageWork(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $this->regenerator->expects(self::never())->method('getOriginalImageNames');
        $run = $this->processor->start('changed', 1, 'categories', 0, true, ShopConstraint::allShops(), 1);
        $this->format = 'jpg,webp';

        $result = $this->batch($run['runId'], 1);

        self::assertSame('failed', $result['status']);
        self::assertSame(RegenerateThumbnailsException::CONTEXT_CHANGED, $result['errorCode']);
        self::assertSame($result, $this->batch($run['runId'], 1));
    }

    public function testWriteErrorStopsBeforePlaceholders(): void
    {
        $type = $this->createMock(ImageType::class);
        $type->method('getId')->willReturn(1);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $this->types->method('findBy')->willReturn([$type]);
        $this->languages->method('findAll')->willReturn([$language]);
        $this->regenerator->method('getOriginalImageNames')->willReturn(['1.jpg']);
        $this->regenerator->method('regenerateImage')->willReturn(['write error']);
        $this->regenerator->expects(self::never())->method('regenerateNoPictureImage');
        $run = $this->processor->start('error', 1, 'categories', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);

        $result = $this->batch($run['runId'], 2);

        self::assertSame('failed', $result['status']);
        self::assertSame(1, $result['processed']);
        self::assertSame(['write error'], $result['errors']);
    }

    #[DataProvider('provideGenerationDomains')]
    public function testRecoverableErrorsDoNotSkipLaterImagesAcrossBatches(bool $products): void
    {
        $type = $this->createMock(ImageType::class);
        $type->method('getId')->willReturn(1);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $this->types->method('findBy')->willReturn([$type]);
        $this->languages->method('findAll')->willReturn([$language]);
        $this->regenerator->expects(self::once())->method('getThumbnailNames')->willReturn(['1-small.jpg']);
        $this->regenerator->expects(self::never())->method('getWatermarkModules');
        $this->regenerator->expects(self::never())->method('regenerateImageWatermark');
        $this->regenerator->expects(self::never())->method('regenerateNoPictureImage');
        $events = [];
        $this->regenerator->method('deleteThumbnail')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'delete_root';
        });
        $firstError = str_repeat('é', 1025);
        $generate = static function (int $id) use (&$events, $firstError): array {
            $events[] = 'generate:' . $id;

            return match ($id) {
                2 => [$firstError, 'Another error on the same image'],
                3 => ['A later image also failed'],
                default => [],
            };
        };
        if ($products) {
            $this->regenerator->expects(self::never())->method('getOriginalImageNames');
            $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 4, 'count' => 4]);
            $this->images->method('getImagesForThumbnailGeneration')->willReturnCallback(static function (int $last, int $maximum, int $limit): array {
                $ids = array_slice(array_values(array_filter([1, 2, 3, 4], static fn (int $id): bool => $id > $last && $id <= $maximum)), 0, $limit);

                return array_map(static fn (int $id): ProductImageForThumbnailGeneration => new ProductImageForThumbnailGeneration(new ImageId($id), new ProductId(1)), $ids);
            });
            $this->regenerator->method('deleteProductImageThumbnails')->willReturnCallback(static function (ImageId $id) use (&$events): void {
                $events[] = 'delete:' . $id->getValue();
            });
            $this->regenerator->expects(self::exactly(4))->method('regenerateProductImage')
                ->willReturnCallback(static fn (ProductImageForThumbnailGeneration $image): array => $generate($image->getImageId()->getValue()));
        } else {
            $this->regenerator->expects(self::once())->method('getOriginalImageNames')->willReturn(['1.jpg', '2.jpg', '3.jpg', '4.jpg']);
            $this->regenerator->expects(self::exactly(4))->method('regenerateImage')
                ->willReturnCallback(static fn (string $directory, string $name): array => $generate((int) $name));
        }

        $run = $this->processor->start('recoverable', 1, $products ? 'products' : 'all', 0, true, ShopConstraint::allShops(), 1);
        $processed = [];
        for ($sequence = 1; $sequence <= 12; ++$sequence) {
            $result = $this->batch($run['runId'], $sequence);
            self::assertSame($result, $this->batch($run['runId'], $sequence));
            if ($result['phase'] === 'generate' && $result['batchCount'] === 1) {
                $processed[] = $result['processed'];
                if ($result['processed'] < 4) {
                    self::assertSame('running', $result['status']);
                    self::assertSame([], $result['errors']);
                }
            }
            if ($result['status'] !== 'running') {
                break;
            }
        }

        self::assertSame('failed', $result['status']);
        self::assertTrue($result['phaseFinished']);
        self::assertSame('generate', $result['phase']);
        self::assertSame('generate', $result['nextPhase']);
        self::assertSame($products ? 'products' : 'categories', $result['nextDomain']);
        self::assertSame([1, 2, 3, 4], $processed);
        self::assertSame([str_repeat('é', 1024)], $result['errors']);
        self::assertSame(array_merge(
            ['delete_root'],
            $products ? ['delete:1', 'delete:2', 'delete:3', 'delete:4'] : [],
            ['generate:1', 'generate:2', 'generate:3', 'generate:4'],
        ), $events);
    }

    public static function provideGenerationDomains(): iterable
    {
        yield 'non-product followed by other domains' => [false];
        yield 'product keyset with a final empty batch' => [true];
    }

    public function testGenerationExceptionStopsImmediately(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $this->regenerator->method('getOriginalImageNames')->willReturn(['1.jpg', '2.jpg']);
        $this->regenerator->expects(self::once())->method('regenerateImage')
            ->willThrowException(new RegenerateThumbnailsWriteException('Image directory is no longer available'));
        $this->regenerator->expects(self::never())->method('regenerateNoPictureImage');
        $run = $this->processor->start('fatal', 1, 'categories', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);

        $result = $this->batch($run['runId'], 2);

        self::assertSame('failed', $result['status']);
        self::assertSame(0, $result['processed']);
        self::assertSame(0, $result['batchCount']);
        self::assertFalse($result['phaseFinished']);
        self::assertSame(['Image directory is no longer available'], $result['errors']);
        self::assertSame($result, $this->batch($run['runId'], 2));
    }

    public function testCancellationAndItsDuplicatesReturnTheSameCheckpoint(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $this->regenerator->expects(self::once())->method('getOriginalImageNames')->willReturn(['1.jpg', '2.jpg']);
        $this->regenerator->expects(self::once())->method('regenerateImage')->willReturn([]);
        $run = $this->processor->start('cancel', 1, 'categories', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);
        $this->batch($run['runId'], 2);

        $cancelled = $this->processor->cancel($run['runId'], 1);

        self::assertSame('cancelled', $cancelled['status']);
        self::assertSame(2, $cancelled['sequence']);
        self::assertSame(1, $cancelled['processed']);
        self::assertSame(0, $cancelled['batchCount']);
        self::assertSame(0, $cancelled['errorCode']);
        self::assertSame([], $cancelled['errors']);
        self::assertSame($cancelled, $this->processor->cancel($run['runId'], 1));
        self::assertSame($cancelled, $this->batch($run['runId'], 2));
        self::assertSame($cancelled, $this->batch($run['runId'], 3));
    }

    public function testExpiredCooperativeBudgetStillProcessesOneImage(): void
    {
        $this->types->method('findBy')->willReturn([]);
        $this->languages->method('findAll')->willReturn([]);
        $first = new ProductImageForThumbnailGeneration(new ImageId(2), new ProductId(1));
        $second = new ProductImageForThumbnailGeneration(new ImageId(7), new ProductId(1));
        $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 7, 'count' => 2]);
        $this->images->expects(self::once())->method('getImagesForThumbnailGeneration')->willReturnCallback(static function () use ($first, $second): array {
            // Exhaust the real cooperative budget before the first image, without a test-only clock.
            usleep(5100000);

            return [$first, $second];
        });
        $this->regenerator->expects(self::once())->method('regenerateProductImage')->with($first, [])->willReturn([]);
        $run = $this->processor->start('budget', 1, 'products', 0, false, ShopConstraint::allShops(), 1);
        $this->batch($run['runId'], 1);

        $result = $this->processor->runBatch($run['runId'], 1, 2, 100, ShopConstraint::allShops(), 1);

        self::assertSame('running', $result['status']);
        self::assertSame(1, $result['batchCount']);
        self::assertSame(1, $result['processed']);
        self::assertFalse($result['phaseFinished']);
        self::assertSame([], $result['errors']);
    }

    public function testAllDomainsReplaceListsAndResetProgressWithoutReplayingEffects(): void
    {
        $domains = ['categories', 'manufacturers', 'suppliers', 'products', 'stores'];
        $originals = [
            'categories' => ['11.jpg', '12.jpg'],
            'manufacturers' => ['21.jpg'],
            'suppliers' => ['31.jpg'],
            'products' => [],
            'stores' => ['51.jpg'],
        ];
        $thumbnails = [
            'categories' => ['11-small.jpg', '12-small.jpg'],
            'manufacturers' => ['21-small.jpg'],
            'suppliers' => ['31-small.jpg'],
            'products' => ['en-default-small.jpg'],
            'stores' => ['51-small.jpg'],
        ];
        $domainByDirectory = [];
        $domainByThumbnail = [];
        $types = [];
        foreach ($domains as $index => $domain) {
            $directory = ImageDomain::from($domain)->getDirectory();
            $domainByDirectory[$directory] = $domain;
            foreach ($thumbnails[$domain] as $name) {
                $domainByThumbnail[$directory . $name] = $domain;
            }
            $type = $this->createMock(ImageType::class);
            $type->method('getId')->willReturn($index + 1);
            $types[$domain] = $type;
        }
        $this->types->method('findBy')->willReturnCallback(static fn (array $criteria): array => [$types[array_key_first($criteria)]]);
        $language = $this->createMock(LanguageInterface::class);
        $language->method('getId')->willReturn(1);
        $language->method('getIsoCode')->willReturn('en');
        $this->languages->method('findAll')->willReturn([$language]);
        $this->languages->method('findOneBy')->with(['id' => 1])->willReturn($language);

        $events = [];
        $this->regenerator->expects(self::exactly(4))->method('getOriginalImageNames')
            ->willReturnCallback(static fn (string $directory): array => $originals[$domainByDirectory[$directory]]);
        $this->regenerator->expects(self::exactly(5))->method('getThumbnailNames')
            ->willReturnCallback(static function (string $directory) use (&$events, $domainByDirectory, $thumbnails): array {
                $domain = $domainByDirectory[$directory];
                $events[] = $domain . ':prepare';

                return $thumbnails[$domain];
            });
        $this->regenerator->method('deleteThumbnail')->willReturnCallback(static function (string $path) use (&$events, $domainByThumbnail): void {
            $events[] = $domainByThumbnail[$path] . ':delete_root:' . basename($path);
        });
        $this->regenerator->method('regenerateImage')->willReturnCallback(static function (string $directory, string $name, array $actualTypes) use (&$events, $domainByDirectory, $types): array {
            $domain = $domainByDirectory[$directory];
            self::assertSame([$types[$domain]], $actualTypes);
            $events[] = $domain . ':generate:' . $name;

            return [];
        });
        $this->images->method('getThumbnailGenerationBounds')->willReturn(['maximumId' => 42, 'count' => 2]);
        $this->images->method('getImagesForThumbnailGeneration')->willReturnCallback(static function (int $last, int $maximum, int $limit): array {
            self::assertSame(42, $maximum);
            $ids = array_slice(array_values(array_filter([41, 42], static fn (int $id): bool => $id > $last)), 0, $limit);

            return array_map(static fn (int $id): ProductImageForThumbnailGeneration => new ProductImageForThumbnailGeneration(new ImageId($id), new ProductId(1)), $ids);
        });
        $this->regenerator->method('deleteProductImageThumbnails')->willReturnCallback(static function (ImageId $id, array $actualTypes) use (&$events, $types): void {
            self::assertSame([$types['products']], $actualTypes);
            $events[] = 'products:delete_product:' . $id->getValue();
        });
        $this->regenerator->method('regenerateProductImage')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image, array $actualTypes) use (&$events, $types): array {
            self::assertSame([$types['products']], $actualTypes);
            $events[] = 'products:generate:' . $image->getImageId()->getValue();

            return [];
        });
        $modules = [['name' => 'watermark']];
        $this->regenerator->method('getWatermarkModules')->willReturn($modules);
        $this->regenerator->method('regenerateImageWatermark')->willReturnCallback(static function (ProductImageForThumbnailGeneration $image, array $actualModules, array $actualTypes) use (&$events, $modules, $types): bool {
            self::assertSame($modules, $actualModules);
            self::assertSame([$types['products']], $actualTypes);
            $events[] = 'products:watermark:' . $image->getImageId()->getValue();

            return true;
        });
        $this->regenerator->method('regenerateNoPictureImage')->willReturnCallback(static function (string $directory, ImageType $type, LanguageInterface $actualLanguage, LanguageInterface $defaultLanguage) use (&$events, $domainByDirectory, $types, $language): bool {
            $domain = $domainByDirectory[$directory];
            self::assertSame($types[$domain], $type);
            self::assertSame($language, $actualLanguage);
            self::assertSame($language, $defaultLanguage);
            $events[] = $domain . ':placeholder';

            return false;
        });

        $run = $this->processor->start('all-domains', 1, 'all', 0, true, ShopConstraint::allShops(), 1);
        $preparedDomains = [];
        $transitions = [];
        $processedByPhase = [];
        $requestedDomain = $run['nextDomain'];
        $requestedPhase = $run['nextPhase'];
        for ($sequence = 1; $sequence <= 60; ++$sequence) {
            $result = $this->batch($run['runId'], $sequence);
            self::assertSame($requestedDomain, $result['domain']);
            self::assertSame($requestedPhase, $result['phase']);
            $requestedDomain = $result['nextDomain'];
            $requestedPhase = $result['nextPhase'];
            $confirmedEvents = $events;
            self::assertSame($result, $this->batch($run['runId'], $sequence));
            self::assertSame($confirmedEvents, $events);
            $domain = $result['domain'];
            $phase = $result['phase'];
            if ($phase === 'prepare') {
                $preparedDomains[] = $domain;
                self::assertSame(0, $result['processed']);
                self::assertSame(0, $result['total']);
                self::assertSame($originals[$domain], $this->cache->getItem('originals')->get());
                self::assertSame($thumbnails[$domain], $this->cache->getItem('thumbnails')->get());
            } else {
                $key = $domain . ':' . $phase;
                $processedByPhase[$key] = ($processedByPhase[$key] ?? 0) + $result['batchCount'];
                self::assertSame($processedByPhase[$key], $result['processed']);
                $expectedTotal = match ($phase) {
                    'delete_root' => count($thumbnails[$domain]),
                    'placeholders' => 1,
                    default => $domain === 'products' ? 2 : count($originals[$domain]),
                };
                self::assertSame($expectedTotal, $result['total']);
            }
            if ($result['nextDomain'] !== $domain) {
                self::assertSame('placeholders', $phase);
                self::assertTrue($result['phaseFinished']);
                self::assertSame('running', $result['status']);
                $nextIndex = array_search($domain, $domains, true) + 1;
                self::assertSame($domains[$nextIndex], $result['nextDomain']);
                self::assertSame('prepare', $result['nextPhase']);
                self::assertFalse($this->cache->hasItem('originals'));
                self::assertFalse($this->cache->hasItem('thumbnails'));
                self::assertSame([
                    'domainIndex' => $nextIndex,
                    'phase' => 'prepare',
                    'cursor' => 0,
                    'processed' => 0,
                    'total' => 0,
                ], $this->cache->getItem('state')->get()['progress']);
                $transitions[] = $result['nextDomain'];
            }
            if ($result['status'] !== 'running') {
                break;
            }
        }

        self::assertSame('finished', $result['status']);
        self::assertSame('stores', $result['domain']);
        self::assertSame('placeholders', $result['phase']);
        self::assertSame([], $result['errors']);
        self::assertSame($domains, $preparedDomains);
        self::assertSame(['manufacturers', 'suppliers', 'products', 'stores'], $transitions);
        self::assertFalse($this->cache->hasItem('originals'));
        self::assertFalse($this->cache->hasItem('thumbnails'));
        $expectedEvents = [];
        foreach ($domains as $domain) {
            $expectedEvents[] = $domain . ':prepare';
            foreach ($thumbnails[$domain] as $name) {
                $expectedEvents[] = $domain . ':delete_root:' . $name;
            }
            if ($domain === 'products') {
                $expectedEvents[] = 'products:delete_product:41';
                $expectedEvents[] = 'products:delete_product:42';
                $expectedEvents[] = 'products:generate:41';
                $expectedEvents[] = 'products:generate:42';
                $expectedEvents[] = 'products:watermark:41';
                $expectedEvents[] = 'products:watermark:42';
            } else {
                foreach ($originals[$domain] as $name) {
                    $expectedEvents[] = $domain . ':generate:' . $name;
                }
            }
            $expectedEvents[] = $domain . ':placeholder';
        }
        self::assertSame($expectedEvents, $events);
    }

    private function batch(string $runId, int $sequence): array
    {
        return $this->processor->runBatch($runId, 1, $sequence, 1, ShopConstraint::allShops(), 1);
    }
}

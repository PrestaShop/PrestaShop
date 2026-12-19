<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter;

use Generator;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Adapter\Product\Image\ProductImagePathFactory;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageNotDeletedException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\QueryResult\ProductImageForThumbnailGeneration;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\ValueObject\ImageId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\ImageType;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class ImageThumbnailsRegeneratorTest extends TestCase
{
    private string $directory;
    private string $executionTime;
    private ImageThumbnailsRegenerator $regenerator;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/thumbnail-regenerator-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->directory);
        $this->executionTime = (string) ini_get('max_execution_time');
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->willReturn('jpg');
        $this->regenerator = new ImageThumbnailsRegenerator(
            $this->createMock(ProductImageRepository::class),
            new ImageFormatConfiguration($configuration),
            $this->createMock(LanguageRepositoryInterface::class),
            $configuration,
            $this->createMock(TranslatorInterface::class),
            new ProductImagePathFactory($this->directory, $this->directory, 'en'),
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        ini_set('max_execution_time', $this->executionTime);
    }

    public function testDeletionPreservesOriginalsAndOtherTypes(): void
    {
        $type = (new ImageType())->setName('home_default');
        foreach (['1.jpg', '1_thumb.jpg', '1-home_default.jpg', '1-home_default2x.webp', 'en-default-home_default.avif', '2-home_default.png', '1-other.jpg'] as $name) {
            touch($this->directory . $name);
        }

        $originals = $this->regenerator->getOriginalImageNames($this->directory);
        sort($originals);
        self::assertSame(['1.jpg', '1_thumb.jpg'], $originals);
        self::assertTrue($this->regenerator->deletePreviousImages($this->directory, [$type]));
        self::assertFileExists($this->directory . '1.jpg');
        self::assertFileExists($this->directory . '1_thumb.jpg');
        self::assertFileExists($this->directory . '1-other.jpg');
        self::assertFileDoesNotExist($this->directory . '1-home_default.jpg');
        self::assertFileDoesNotExist($this->directory . '1-home_default2x.webp');
        self::assertFileDoesNotExist($this->directory . 'en-default-home_default.avif');
        self::assertFileDoesNotExist($this->directory . '2-home_default.png');
    }

    public function testExistingThumbnailIsSkippedEvenWithoutOriginal(): void
    {
        $type = (new ImageType())->setName('home_default');
        touch($this->directory . '1-home_default.jpg');

        self::assertSame([], $this->regenerator->regenerateImage($this->directory, '1.jpg', [$type]));
        $this->regenerator->deleteThumbnail($this->directory . 'already-removed.jpg');
        self::assertFileExists($this->directory . '1-home_default.jpg');
    }

    public function testDanglingThumbnailSymlinkIsDeleted(): void
    {
        $path = $this->directory . '1-home_default.jpg';
        if (!function_exists('symlink') || !@symlink($this->directory . 'missing.jpg', $path)) {
            self::markTestSkipped('Creating symbolic links is not supported or permitted.');
        }

        self::assertTrue(is_link($path));
        self::assertFalse(file_exists($path));

        $this->regenerator->deleteThumbnail($path);

        self::assertFalse(is_link($path));
        self::assertFileDoesNotExist($path);
    }

    public function testFailedUnlinkIsReported(): void
    {
        $path = $this->directory . '1-home_default.jpg';
        mkdir($path);

        $this->expectException(ImageNotDeletedException::class);

        $this->regenerator->deleteThumbnail($path);
    }

    public function testMissingDirectoryFailsBatchButKeepsSynchronousSkip(): void
    {
        rmdir($this->directory);
        $type = (new ImageType())->setName('home_default');
        self::assertSame([], $this->regenerator->regenerateImage($this->directory, '1.jpg', [$type], true));

        $this->expectException(RegenerateThumbnailsWriteException::class);
        $this->regenerator->regenerateImage($this->directory, '1.jpg', [$type]);
    }

    public function testSynchronousProductGenerationReadsFormatsOnceForAllImagesAndTypes(): void
    {
        $images = [
            new ProductImageForThumbnailGeneration(new ImageId(1), new ProductId(1)),
            new ProductImageForThumbnailGeneration(new ImageId(2), new ProductId(1)),
        ];
        $types = [(new ImageType())->setName('home_default'), (new ImageType())->setName('cart_default')];
        $paths = new ProductImagePathFactory($this->directory, $this->directory, 'en');
        foreach ($images as $image) {
            mkdir($paths->getImageFolder($image->getImageId()));
            file_put_contents($paths->getPath($image->getImageId()), 'original');
            foreach ($types as $type) {
                foreach (['jpg', 'webp'] as $format) {
                    touch($paths->getPathByType($image->getImageId(), $type->getName(), $format));
                }
            }
        }
        $repository = $this->createMock(ProductImageRepository::class);
        $repository->method('iterateImagesForThumbnailGeneration')->willReturnCallback(static function () use ($images): Generator {
            yield from $images;
        });
        $formats = $this->createMock(ImageFormatConfiguration::class);
        $formats->expects(self::once())->method('getGenerationFormats')->willReturn(['jpg', 'webp']);
        $regenerator = new ImageThumbnailsRegenerator(
            $repository,
            $formats,
            $this->createMock(LanguageRepositoryInterface::class),
            $this->createMock(ConfigurationInterface::class),
            $this->createMock(TranslatorInterface::class),
            $paths,
        );

        self::assertSame([], $regenerator->regenerateNewImages($this->directory, $types, true));
    }
}

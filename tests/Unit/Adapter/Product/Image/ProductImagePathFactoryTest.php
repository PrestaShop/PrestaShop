<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Adapter\Product\Image;

use Generator;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Product\Image\ProductImagePathFactory;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\ValueObject\ImageId;

class ProductImagePathFactoryTest extends TestCase
{
    /**
     * @param string $pathToBaseDir
     * @param string $temporaryImgDir
     * @param string $contextLangIsoCode
     */
    #[DataProvider('getArgumentsForSmokeTest')]
    public function testConstructImagePathFactory(
        string $pathToBaseDir,
        string $temporaryImgDir,
        string $contextLangIsoCode
    ): void {
        $imagePathFactory = new ProductImagePathFactory(
            $pathToBaseDir,
            $temporaryImgDir,
            $contextLangIsoCode
        );
        Assert::assertInstanceOf(ProductImagePathFactory::class, $imagePathFactory);
    }

    /**
     * @param string $pathToBaseDir
     * @param ImageId $imageId
     * @param string $expected
     */
    #[DataProvider('getDataForBaseImagePathBuilding')]
    public function testGetPath(string $pathToBaseDir, ImageId $imageId, string $expected): void
    {
        $imagePathFactory = $this->buildImagePathFactory($pathToBaseDir);

        Assert::assertEquals($expected, $imagePathFactory->getPath($imageId));
    }

    /**
     * @param string $pathToBaseDir
     * @param ImageId $imageId
     * @param string $type
     * @param string $expected
     */
    #[DataProvider('getDataForPathByType')]
    public function testGetPathByType(string $pathToBaseDir, ImageId $imageId, string $type, string $expected): void
    {
        $imagePathFactory = $this->buildImagePathFactory($pathToBaseDir);

        Assert::assertEquals($expected, $imagePathFactory->getPathByType($imageId, $type));
    }

    /**
     * @param string $pathToBaseDir
     * @param ImageId $imageId
     * @param string $expected
     */
    #[DataProvider('getDataForImageFolder')]
    public function testGetImageFolder(string $pathToBaseDir, ImageId $imageId, string $expected): void
    {
        $imagePathFactory = $this->buildImagePathFactory($pathToBaseDir);

        Assert::assertEquals($expected, $imagePathFactory->getImageFolder($imageId));
    }

    /**
     * @param string $pathToBaseDir
     * @param string $type
     * @param string|null $langIso
     * @param string $expected
     */
    #[DataProvider('getDataForNoImagePath')]
    public function testGetNoImagePath(string $pathToBaseDir, string $type, ?string $langIso, string $expected): void
    {
        $imagePathFactory = $this->buildImagePathFactory($pathToBaseDir);

        Assert::assertEquals($expected, $imagePathFactory->getNoImagePath($type, $langIso));
    }

    /**
     * @return Generator
     */
    public static function getArgumentsForSmokeTest(): Generator
    {
        yield ['/img/p/', 'img/tmp', 'en'];
        yield ['/img', 'img/tmp', 'en'];
        yield ['/img', 'img/tmp', 'lt'];
    }

    /**
     * @return Generator
     */
    public static function getDataForBaseImagePathBuilding(): Generator
    {
        yield ['/img/p', new ImageId(10), '/img/p/1/0/10.jpg'];
        yield ['whatever/img/p', new ImageId(11), 'whatever/img/p/1/1/11.jpg'];
        yield ['img/p/', new ImageId(2504), 'img/p/2/5/0/4/2504.jpg'];
    }

    /**
     * @return Generator
     */
    public static function getDataForPathByType(): Generator
    {
        yield ['/img/p/', new ImageId(10), ProductImagePathFactory::IMAGE_TYPE_SMALL_DEFAULT, '/img/p/1/0/10-small_default.jpg'];
        yield ['/img/p', new ImageId(11), ProductImagePathFactory::IMAGE_TYPE_MEDIUM_DEFAULT, '/img/p/1/1/11-medium_default.jpg'];
        yield ['img/p/', new ImageId(2504), ProductImagePathFactory::IMAGE_TYPE_LARGE_DEFAULT, 'img/p/2/5/0/4/2504-large_default.jpg'];
        yield ['/img/p/', new ImageId(2504), ProductImagePathFactory::IMAGE_TYPE_CART_DEFAULT, '/img/p/2/5/0/4/2504-cart_default.jpg'];
        yield ['/img/p/', new ImageId(2504), ProductImagePathFactory::IMAGE_TYPE_HOME_DEFAULT, '/img/p/2/5/0/4/2504-home_default.jpg'];
    }

    public static function getDataForImageFolder(): Generator
    {
        yield ['/img/p/', new ImageId(10), '/img/p/1/0'];
        yield ['/img/p', new ImageId(11), '/img/p/1/1'];
        yield ['img/p/', new ImageId(2504), 'img/p/2/5/0/4'];
        yield ['/img/p/', new ImageId(2504), '/img/p/2/5/0/4'];
    }

    public static function getDataForNoImagePath(): Generator
    {
        yield ['/img/p', 'small_default', null, '/img/p/en-default-small_default.jpg'];
        yield ['/img/p', 'medium_default', 'lt', '/img/p/lt-default-medium_default.jpg'];
        yield ['/img/p', 'large_default', 'fr', '/img/p/fr-default-large_default.jpg'];
    }

    /**
     * @param string $pathToBaseDir
     *
     * @return ProductImagePathFactory
     */
    private function buildImagePathFactory(string $pathToBaseDir): ProductImagePathFactory
    {
        return new ProductImagePathFactory(
            $pathToBaseDir,
            '/img/tmp/',
            'en'
        );
    }
}

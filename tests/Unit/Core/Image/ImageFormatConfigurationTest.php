<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject\ProductImageFormatExclusions;
use PrestaShop\PrestaShop\Core\Image\Exception\ImageFormatConfigurationException;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;

class ImageFormatConfigurationTest extends TestCase
{
    public function testProductExclusionsOnlyNarrowTheConfiguredFormats(): void
    {
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('get')->willReturnCallback(static fn (string $key) => match ($key) {
            ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY => 'webp,avif',
            ProductImageFormatExclusions::CONFIGURATION_KEY => '{"webp":[1,2],"avif":[2,3]}',
            default => null,
        });
        $formats = new ImageFormatConfiguration($configuration);

        self::assertSame(['jpg', 'avif'], $formats->getProductGenerationFormats(1));
        self::assertSame(['jpg'], $formats->getProductGenerationFormats(2));
        self::assertSame(['jpg', 'webp'], $formats->getProductGenerationFormats(3));
        self::assertSame(['jpg', 'webp', 'avif'], $formats->getProductGenerationFormats(4));
        self::assertSame(['jpg', 'webp', 'avif'], $formats->getGenerationFormats());
    }

    public function testMissingExclusionsKeepExistingSettings(): void
    {
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('get')->willReturnCallback(static fn (string $key) => ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY === $key ? 'webp' : null);

        self::assertSame(['jpg', 'webp'], (new ImageFormatConfiguration($configuration))->getProductGenerationFormats(1));
    }

    /**
     * Checks if format list given from configuration will be properly processed
     *
     * @param string $confData
     * @param array $expectedResult
     *
     * @return void
     */
    #[DataProvider('dataProviderGetGenerationFormats')]
    public function testGetGenerationFormats(string $confData, array $expectedResult): void
    {
        $configuration = $this->getMockBuilder(Configuration::class)
            ->getMock();

        $configuration->method('get')->willReturn($confData);
        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $result = $imageFormatConfiguration->getGenerationFormats();

        $this->assertEquals($expectedResult, $result);
    }

    /**
     * Checks that wrong format throw right exception in addInvalidGenerationFormat method
     *
     * @return void
     *
     * @throws ImageFormatConfigurationException
     */
    public function testAddInvalidGenerationFormat(): void
    {
        $configuration = $this->getMockBuilder(Configuration::class)
            ->getMock();
        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->expectException(ImageFormatConfigurationException::class);

        $imageFormatConfiguration->addGenerationFormat('does_not_exist');
    }

    /**
     * Checks that wrong format throw right exception in setListOfGenerationFormats method
     *
     * @param array $formatList
     *
     * @return void
     */
    #[DataProvider('setListOfGenerationFormatsProvider')]
    public function testSetListOfGenerationFormats(array $formatList): void
    {
        $configuration = $this->getMockBuilder(Configuration::class)
            ->getMock();
        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->expectException(ImageFormatConfigurationException::class);

        $imageFormatConfiguration->setListOfGenerationFormats($formatList);
    }

    /**
     * Checks if single provided format will be in the final list of formats returned.
     *
     * @param string $input
     * @param string $confData
     * @param bool $expectedResult
     *
     * @return void
     */
    #[DataProvider('isGenerationFormatSetProvider')]
    public function testIsGenerationFormatSet(string $input, string $confData, bool $expectedResult): void
    {
        $configuration = $this->getMockBuilder(Configuration::class)
            ->getMock();
        $configuration->method('get')->willReturn($confData);
        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertEquals($expectedResult, $imageFormatConfiguration->isGenerationFormatSet($input));
    }

    /**
     * @return array[]
     */
    public static function dataProviderGetGenerationFormats(): array
    {
        return [
            ['jpg,png,webp', ['jpg', 'png', 'webp']],
            ['jpg', ['jpg']],
            ['png,avif', ['jpg', 'png', 'avif']], // JPG fallback will be always added
        ];
    }

    /**
     * @return array[]
     */
    public static function setListOfGenerationFormatsProvider(): array
    {
        return [
            [['jpg', 'png', 'fake']],
            [['fake']],
        ];
    }

    /**
     * @return array[]
     */
    public static function isGenerationFormatSetProvider()
    {
        return [
            ['jpg', 'png,avif,webp', true], // JPG is always added as a base format
            ['jpg', 'jpg,avif,webp', true],
            ['jpg', '', true], // JPG is always added even if configuration is corrupted
            ['png', 'webp', false],
            ['mp4', 'jpg,avif,webp', false], // MP4 format is not supported
        ];
    }
}

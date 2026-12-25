<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Image;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Core\Image\Exception\ImageFormatConfigurationException;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use RuntimeException;
use stdClass;

class ImageFormatConfigurationTest extends TestCase
{
    /**
     * Checks if format list given from configuration will be properly processed
     *
     * @dataProvider dataProviderGetGenerationFormats
     *
     * @param string $confData
     * @param array $expectedResult
     *
     * @return void
     */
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
     * @dataProvider setListOfGenerationFormatsProvider
     *
     * @param array $formatList
     *
     * @return void
     */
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
     * @dataProvider isGenerationFormatSetProvider
     *
     * @param string $input
     * @param string $confData
     * @param bool $expectedResult
     *
     * @return void
     */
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
    public function dataProviderGetGenerationFormats(): array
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
    public function setListOfGenerationFormatsProvider(): array
    {
        return [
            [['jpg', 'png', 'fake']],
            [['fake']],
        ];
    }

    /**
     * @return array[]
     */
    public function isGenerationFormatSetProvider()
    {
        return [
            ['jpg', 'png,avif,webp', true], // JPG is always added as a base format
            ['jpg', 'jpg,avif,webp', true],
            ['jpg', '', true], // JPG is always added even if configuration is corrupted
            ['png', 'webp', false],
            ['mp4', 'jpg,avif,webp', false], // MP4 format is not supported
        ];
    }

    public function testAddGenerationFormatUpdatesCachedFormats(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->with(ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY, 'jpg,webp');

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertFalse($imageFormatConfiguration->isGenerationFormatSet('webp'));

        $imageFormatConfiguration->addGenerationFormat('webp');

        $this->assertSame(['jpg', 'webp'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertTrue($imageFormatConfiguration->isGenerationFormatSet('webp'));
    }

    public function testSetListOfGenerationFormatsUpdatesCachedFormats(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg,png');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->with(ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY, 'webp,avif');

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg', 'png'], $imageFormatConfiguration->getGenerationFormats());

        $imageFormatConfiguration->setListOfGenerationFormats(['webp', 'avif']);

        $this->assertSame(['jpg', 'webp', 'avif'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertFalse($imageFormatConfiguration->isGenerationFormatSet('png'));
        $this->assertTrue($imageFormatConfiguration->isGenerationFormatSet('webp'));
        $this->assertTrue($imageFormatConfiguration->isGenerationFormatSet('avif'));
    }

    public function testSetListOfGenerationFormatsDeduplicatesAndKeepsDefaultFormatFirst(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->with(ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY, 'png,jpg,webp');

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg'], $imageFormatConfiguration->getGenerationFormats());

        $imageFormatConfiguration->setListOfGenerationFormats(['png', 'jpg', 'webp', 'png']);

        $this->assertSame(['jpg', 'png', 'webp'], $imageFormatConfiguration->getGenerationFormats());
    }

    public function testSetListOfGenerationFormatsWithEmptyListResetsCacheToDefaultFormat(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg,webp');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->with(ImageFormatConfiguration::IMAGE_FORMAT_CONFIGURATION_KEY, '');

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg', 'webp'], $imageFormatConfiguration->getGenerationFormats());

        $imageFormatConfiguration->setListOfGenerationFormats([]);

        $this->assertSame(['jpg'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertFalse($imageFormatConfiguration->isGenerationFormatSet('webp'));
        $this->assertTrue($imageFormatConfiguration->isGenerationFormatSet('jpg'));
    }

    public function testGetGenerationFormatsDoesNotCacheFallbackWhenReadFails(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration
            ->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls(
                $this->throwException(new RuntimeException('read error')),
                'jpg,webp'
            );

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        try {
            $imageFormatConfiguration->getGenerationFormats();
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('read error', $exception->getMessage());
        }

        $this->assertSame(['jpg', 'webp'], $imageFormatConfiguration->getGenerationFormats());
    }

    public function testAddGenerationFormatDoesNotMutateCacheWhenPersistenceFails(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->willThrowException(new RuntimeException('storage error'));

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg'], $imageFormatConfiguration->getGenerationFormats());

        try {
            $imageFormatConfiguration->addGenerationFormat('webp');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('storage error', $exception->getMessage());
        }

        $this->assertSame(['jpg'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertFalse($imageFormatConfiguration->isGenerationFormatSet('webp'));
    }

    public function testSetListOfGenerationFormatsDoesNotMutateCacheWhenPersistenceFails(): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn('jpg,png');
        $configuration
            ->expects($this->once())
            ->method('set')
            ->willThrowException(new RuntimeException('storage error'));

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame(['jpg', 'png'], $imageFormatConfiguration->getGenerationFormats());

        try {
            $imageFormatConfiguration->setListOfGenerationFormats(['webp']);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('storage error', $exception->getMessage());
        }

        $this->assertSame(['jpg', 'png'], $imageFormatConfiguration->getGenerationFormats());
        $this->assertFalse($imageFormatConfiguration->isGenerationFormatSet('webp'));
    }

    /**
     * @dataProvider nonStringFormatListProvider
     *
     * @param array<int, mixed> $formatList
     */
    public function testSetListOfGenerationFormatsRejectsNonStringValues(array $formatList): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->expects($this->never())->method('set');

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->expectException(ImageFormatConfigurationException::class);

        $imageFormatConfiguration->setListOfGenerationFormats($formatList);
    }

    /**
     * @return array<string, array{0: array<int, mixed>}>
     */
    public static function nonStringFormatListProvider(): array
    {
        return [
            'boolean true' => [[true]],
            'boolean false' => [[false]],
            'null value' => [[null]],
            'integer zero' => [[0]],
            'integer one' => [[1]],
            'nested array' => [[['jpg']]],
            'non-stringable object' => [[new stdClass()]],
            'valid followed by boolean true' => [['jpg', true]],
        ];
    }

    /**
     * @dataProvider nonStringAndWhitespaceConfigurationValuesProvider
     *
     * @param mixed $confData
     * @param string[] $expectedResult
     */
    public function testGetGenerationFormatsHandlesNonStringAndWhitespaceValues(mixed $confData, array $expectedResult): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturn($confData);

        $imageFormatConfiguration = new ImageFormatConfiguration($configuration);

        $this->assertSame($expectedResult, $imageFormatConfiguration->getGenerationFormats());
    }

    /**
     * @return array<string, array{0: mixed, 1: string[]}>
     */
    public static function nonStringAndWhitespaceConfigurationValuesProvider(): array
    {
        return [
            'null config' => [null, ['jpg']],
            'boolean false config' => [false, ['jpg']],
            'boolean true config' => [true, ['jpg']],
            'integer config' => [123, ['jpg']],
            'array config' => [['jpg', 'webp'], ['jpg']],
            'whitespace and duplicates' => [' jpg , webp , avif , webp ', ['jpg', 'webp', 'avif']],
            'empty segments' => [',,png,,', ['jpg', 'png']],
            'whitespace only' => ['   ', ['jpg']],
        ];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\SqlManager\Exporter;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\SqlRequestExecutionResult;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\SqlRequestSettings;
use PrestaShop\PrestaShop\Core\Domain\SqlManagement\ValueObject\SqlRequestId;
use PrestaShop\PrestaShop\Core\Export\Data\ExportableDataInterface;
use PrestaShop\PrestaShop\Core\Export\FileWriter\FileWriterInterface;
use PrestaShop\PrestaShop\Core\SqlManager\Exporter\SqlRequestExporter;
use SplFileInfo;

class SqlRequestExporterTest extends TestCase
{
    public function testExportConvertsContentToIso88591WhenConfigured(): void
    {
        $data = $this->exportWithEncoding(2);

        // é is a single 0xE9 byte in ISO-8859-1, not the UTF-8 pair 0xC3 0xA9
        $this->assertSame(['id', "caf\xE9"], $data->getTitles());
        $this->assertSame(
            [
                [1, "na\xEFve", null, 12.5],
                // characters ISO-8859-1 cannot represent become '?'
                [2, '?', '?', 0],
            ],
            $data->getRows()
        );
    }

    /**
     * @dataProvider provideUtf8EncodingValues
     */
    public function testExportKeepsUtf8ContentOtherwise($encodingValue): void
    {
        $data = $this->exportWithEncoding($encodingValue);

        $this->assertSame(['id', 'café'], $data->getTitles());
        $this->assertSame(
            [
                [1, 'naïve', null, 12.5],
                [2, '€', '李', 0],
            ],
            $data->getRows()
        );
    }

    public function provideUtf8EncodingValues(): array
    {
        return [
            'utf-8 configured' => [1],
            'not configured' => [null],
            'unknown value' => [99],
        ];
    }

    private function exportWithEncoding($encodingValue): ExportableDataInterface
    {
        $capturedData = null;
        $writer = $this->createMock(FileWriterInterface::class);
        $writer->method('write')
            ->willReturnCallback(
                function (string $fileName, ExportableDataInterface $data, string $separator) use (&$capturedData): SplFileInfo {
                    $capturedData = $data;

                    return new SplFileInfo($fileName);
                }
            );

        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->willReturnMap([
            [SqlRequestSettings::FILE_ENCODING, $encodingValue],
            [SqlRequestSettings::FILE_SEPARATOR, ';'],
        ]);

        $exporter = new SqlRequestExporter($writer, $configuration);
        $exporter->exportToFile(
            new SqlRequestId(1),
            new SqlRequestExecutionResult(
                ['id', 'café'],
                [
                    [1, 'naïve', null, 12.5],
                    [2, '€', '李', 0],
                ]
            )
        );

        return $capturedData;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Export\FileWriter;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Export\Data\ExportableData;
use PrestaShop\PrestaShop\Core\Export\ExportDirectory;
use PrestaShop\PrestaShop\Core\Export\FileWriter\ExportCsvFileWriter;
use PrestaShop\PrestaShop\Core\Util\File\Utf8Bom;

final class ExportCsvFileWriterTest extends TestCase
{
    private string $adminDirectory;

    protected function setUp(): void
    {
        $this->adminDirectory = sys_get_temp_dir() . '/' . uniqid('export_csv_', true);
        mkdir($this->adminDirectory . '/export', 0777, true);
    }

    protected function tearDown(): void
    {
        unlink($this->adminDirectory . '/export/export.csv');
        rmdir($this->adminDirectory . '/export');
        rmdir($this->adminDirectory);
    }

    public function testTheFileStartsWithAByteOrderMark(): void
    {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->with('_PS_ADMIN_DIR_')->willReturn($this->adminDirectory);

        $writer = new ExportCsvFileWriter(new ExportDirectory($configuration));
        $writer->write('export.csv', new ExportableData(['id', 'price'], [['1', "10 \u{20ac}"]]));

        $this->assertSame(
            Utf8Bom::SEQUENCE . "id;price\n1;\"10 \u{20ac}\"\n",
            file_get_contents($this->adminDirectory . '/export/export.csv')
        );
    }
}

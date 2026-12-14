<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Import\File;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Import\File\CsvFileReader;
use PrestaShop\PrestaShop\Core\Import\File\FileOpenerInterface;
use PrestaShop\PrestaShop\Core\Util\File\Utf8Bom;
use SplFileInfo;

final class CsvFileReaderTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'csv');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    /**
     * @dataProvider provideByteOrderMarks
     */
    public function testTheFirstHeaderCellHoldsNoByteOrderMark(string $prefix): void
    {
        file_put_contents($this->path, $prefix . "id;name\n1;caf\u{e9}\n");
        $opener = $this->createMock(FileOpenerInterface::class);
        $opener->method('open')->willReturn(fopen($this->path, 'r'));

        $rows = [];
        foreach ((new CsvFileReader($opener))->read(new SplFileInfo($this->path)) as $row) {
            $rows[] = [$row->offsetGet(0)->getValue(), $row->offsetGet(1)->getValue()];
        }

        $this->assertSame([['id', 'name'], ['1', "caf\u{e9}"]], $rows);
    }

    public static function provideByteOrderMarks(): iterable
    {
        yield 'with a byte order mark' => [Utf8Bom::SEQUENCE];
        yield 'without a byte order mark' => [''];
    }
}

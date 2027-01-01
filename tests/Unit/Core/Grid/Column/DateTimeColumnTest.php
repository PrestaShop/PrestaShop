<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Column;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DateTimeColumn;

class DateTimeColumnTest extends TestCase
{
    public function testItUsesTheLanguageDateTimeFormatByDefault(): void
    {
        $column = (new DateTimeColumn('date_add'))->setOptions(['field' => 'date_add']);

        $this->assertNull($column->getOptions()['format']);
        $this->assertFalse($column->getOptions()['date_only']);
    }

    public function testItCanUseTheLanguageDateFormatOnly(): void
    {
        $column = (new DateTimeColumn('date_add'))->setOptions(['field' => 'date_add', 'date_only' => true]);

        $this->assertNull($column->getOptions()['format']);
        $this->assertTrue($column->getOptions()['date_only']);
    }

    public function testAnExplicitFormatIsKeptWithNonBreakingHyphens(): void
    {
        $column = (new DateTimeColumn('date_add'))->setOptions(['field' => 'date_add', 'format' => 'Y-m-d H:i']);

        $this->assertSame(DateTimeColumn::DATETIME_WITHOUT_SECONDS, $column->getOptions()['format']);
    }
}

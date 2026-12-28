<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use DateRange;
use Db;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class DateRangeTest extends KernelTestCase
{
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(['date_range']);
    }

    public function testGetCurrentRangeCreatesTheRangeOfTheDayWithoutDeprecation(): void
    {
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'date_range`');

        $deprecations = [];
        set_error_handler(
            static function (int $errno, string $errstr, string $errfile) use (&$deprecations): bool {
                if (!str_ends_with($errfile, 'DateRange.php')) {
                    return false;
                }
                $deprecations[] = $errstr;

                return true;
            },
            E_DEPRECATED
        );
        try {
            $idDateRange = DateRange::getCurrentRange();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);

        $dateRange = new DateRange((int) $idDateRange);
        $this->assertSame(date('Y-m-d') . ' 00:00:00', $dateRange->time_start);
        $this->assertSame(date('Y-m-d H:i:s', strtotime(date('Y-m-d')) + 86399), $dateRange->time_end);
    }
}

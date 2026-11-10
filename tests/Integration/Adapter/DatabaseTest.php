<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Database;

class DatabaseTest extends TestCase
{
    public static function providerEscape(): iterable
    {
        yield ['hello', 'hello'];
        yield [42, 42];
        yield [4.2, 4.2];

        // PostgreSQL's standard-conforming strings only double the single quote
        if (_DB_TYPE_ == 'pgsql') {
            yield ['\'\'inject', '\'inject'];
            yield ['"inject', '"inject'];
            yield ['4\'\'200', '4\'200'];

            return;
        }

        yield ['\\\'inject', '\'inject'];
        yield ['\\"inject', '"inject'];
        yield ['4\\\'200', '4\'200'];
    }

    #[DataProvider('providerEscape')]
    public function testValuesAreEscaped($expected, $actual): void
    {
        $db = new Database();
        $this->assertEquals($expected, $db->escape($actual));
    }
}

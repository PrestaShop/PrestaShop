<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use PHPUnit\Framework\TestCase;

class SqlEscapingTest extends TestCase
{
    /**
     * @dataProvider provideIdentifiers
     */
    public function testBqSqlKeepsTheWholeInputInsideTheIdentifier(string $identifier, string $expected): void
    {
        $this->assertSame($expected, bqSQL($identifier));
    }

    public function provideIdentifiers(): iterable
    {
        yield 'valid name' => ['id_product', 'id_product'];
        yield 'empty string' => ['', ''];
        yield 'inner backtick' => ['a`b', 'a``b'];
        yield 'trailing backtick' => ['a`', 'a``'];
        yield 'already doubled backtick' => ['a``b', 'a````b'];
        yield 'closing attempt' => ['a` , 2 AS y -- ', 'a`` , 2 AS y -- '];
    }

    public function testPSqlLeavesBackticksUntouched(): void
    {
        $this->assertSame('a`b', pSQL('a`b'));
    }
}

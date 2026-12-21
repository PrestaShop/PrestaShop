<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Db;

if (!defined('_DB_PREFIX_')) {
    define('_DB_PREFIX_', 'test_');
}

use DbQuery;
use MockDb;
use PHPUnit\Framework\TestCase;

class DbGetRowTest extends TestCase
{
    /**
     * @dataProvider provideQueries
     */
    public function testGetRowAddsLimitOnlyOnce($sql, string $expectedSql): void
    {
        $db = new class() extends MockDb {
            /** @var string[] */
            public $executedQueries = [];

            protected function _query($sql)
            {
                $this->executedQueries[] = $sql;

                return true;
            }
        };

        $db->getRow($sql, false);

        $this->assertSame([$expectedSql], $db->executedQueries);
    }

    public static function provideQueries(): iterable
    {
        yield 'no limit' => ['SELECT a FROM t', 'SELECT a FROM t LIMIT 1'];
        yield 'trailing semicolon and spaces' => ["SELECT a FROM t ;\n", 'SELECT a FROM t LIMIT 1'];
        yield 'limit 1' => ['SELECT a FROM t LIMIT 1', 'SELECT a FROM t LIMIT 1'];
        yield 'lowercase limit with trailing semicolon' => ['SELECT a FROM t limit 1;', 'SELECT a FROM t limit 1'];
        yield 'limit with offset, comma syntax' => ['SELECT a FROM t LIMIT 10, 1', 'SELECT a FROM t LIMIT 10, 1'];
        yield 'limit with OFFSET keyword' => ['SELECT a FROM t LIMIT 1 OFFSET 10', 'SELECT a FROM t LIMIT 1 OFFSET 10'];
        yield 'limit on its own line' => ["SELECT a\nFROM t\nLIMIT 1", "SELECT a\nFROM t\nLIMIT 1"];
        yield 'limit in a subquery only' => [
            'SELECT a FROM t WHERE id IN (SELECT id FROM u LIMIT 5)',
            'SELECT a FROM t WHERE id IN (SELECT id FROM u LIMIT 5) LIMIT 1',
        ];
        yield 'limit inside a string literal' => [
            "SELECT a FROM t WHERE b = 'LIMIT 1'",
            "SELECT a FROM t WHERE b = 'LIMIT 1' LIMIT 1",
        ];
        yield 'column whose name ends with limit' => [
            'SELECT a FROM t WHERE credit_limit = 1',
            'SELECT a FROM t WHERE credit_limit = 1 LIMIT 1',
        ];
        yield 'DbQuery without limit' => [
            (new DbQuery())->select('a')->from('t'),
            "SELECT a\nFROM `test_t` LIMIT 1",
        ];
        yield 'DbQuery with limit' => [
            (new DbQuery())->select('a')->from('t')->limit(1),
            "SELECT a\nFROM `test_t`\nLIMIT 1",
        ];
    }
}

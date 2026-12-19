<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Classes;

use Cache;
use CacheMemcache;
use PHPUnit\Framework\TestCase;

class CacheTest extends TestCase
{
    private $cacheArray = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::setInstanceForTesting($this->createCacheSharingTheArray());
    }

    /**
     * Each instance keeps its own copy of the table maps, like a PHP process, while sharing the stored entries.
     */
    private function createCacheSharingTheArray(): CacheMemcache
    {
        $memcachedMock = $this->getMockBuilder(CacheMemcache::class)
            ->onlyMethods(['_set', '_get', '_delete', '_deleteMulti'])
            ->getMock();

        $memcachedMock->method('_get')->willReturnCallback([$this, 'getFromArray']);
        $memcachedMock->method('_set')->willReturnCallback([$this, 'setIntoArray']);
        $memcachedMock->method('_delete')->willReturnCallback([$this, 'deleteFromArray']);
        $memcachedMock->method('_deleteMulti')->willReturnCallback([$this, 'deleteMultiFromArray']);

        return $memcachedMock;
    }

    protected function tearDown(): void
    {
        $this->cacheArray = [];
        Cache::deleteTestingInstance();
    }

    public function getFromArray()
    {
        $args = func_get_args();

        return $this->cacheArray[$args[0]] ?? null;
    }

    public function deleteMultiFromArray(): void
    {
        $args = func_get_args();
        foreach ($args[0] as $arg) {
            unset($this->cacheArray[$arg]);
        }
    }

    public function deleteFromArray(): void
    {
        $args = func_get_args();
        unset($this->cacheArray[$args[0]]);
    }

    public function setIntoArray(): void
    {
        $args = func_get_args();
        $this->cacheArray[$args[0]] = $args[1];
    }

    /**
     * When we set a query into cache
     * Then the cache should contain an entry with the cache key and its result
     * AND entries which link each table from the query to the cache key
     */
    public function testSetQuery(): void
    {
        $queries = $this->selectDataProvider();
        foreach ($queries as $query) {
            Cache::getInstance()->setQuery($query, ['queryResult']);
        }

        foreach ($queries as $query) {
            $queryHash = Cache::getInstance()->getQueryHash($query);

            // check the query is in the cache
            $this->assertArrayHasKey($queryHash, $this->cacheArray);

            $tableLists = Cache::getInstance()->getTables($query);
            foreach ($tableLists as $table) {
                $tableCacheKey = Cache::getInstance()->getTableMapCacheKey($table);

                // check the table cache key is in the cache
                $this->assertArrayHasKey($tableCacheKey, $this->cacheArray);

                // check the query hash is in the table map
                $this->assertArrayHasKey($queryHash, $this->cacheArray[$tableCacheKey]);
            }
        }
    }

    /**
     * When we set a query into cache AND the cache is full
     * Then we should make room into the cache by removing some entries
     * No LRU strategy used here
     */
    public function testSetQueryWithCacheFull(): void
    {
        Cache::getInstance()->setMaxCachedObjectsByTable(2);

        $queries = $this->selectDataProvider();
        $i = 0;
        foreach ($queries as $query) {
            ++$i;
            Cache::getInstance()->setQuery($query, ['queryResult ' . $i]);
        }

        $this->assertCount(4, $this->cacheArray);

        foreach ($queries as $query) {
            $tableLists = Cache::getInstance()->getTables($query);
            foreach ($tableLists as $table) {
                $tableCacheKey = Cache::getInstance()->getTableMapCacheKey($table);

                // check the table cache key is in the cache
                $this->assertArrayHasKey($tableCacheKey, $this->cacheArray);

                // check the query hash is in the table map
                $this->assertCount(2, $this->cacheArray[$tableCacheKey]);
            }

            break;
        }

        // check the cache only contains two keys (+ 2 table keys)
        $this->assertCount(4, $this->cacheArray);
    }

    /**
     * When we set a query into cache AND the cache is full
     * Then we should make room into the cache by removing some entries using a LRU strategy.
     * We verify the LRU strategy is working properly
     */
    public function testCacheLRUWithCacheFull(): void
    {
        Cache::getInstance()->setMaxCachedObjectsByTable(4);

        $queries = $this->selectDataProvider();
        $i = 0;
        foreach ($queries as $query) {
            Cache::getInstance()->setQuery($query, ['queryResult ' . $i]);
            if ($i == 3) {
                break;
            }
            ++$i;
        }

        // increment the counter for query 1 and 3
        Cache::getInstance()->incrementQueryCounter($queries[1]);
        Cache::getInstance()->incrementQueryCounter($queries[3]);
        Cache::getInstance()->incrementQueryCounter($queries[3]);

        $this->assertCount(6, $this->cacheArray);

        // inserting a new entry should update the query counter, and the LRU logic
        // should evict 0 and 2 query from the cache
        Cache::getInstance()->setQuery($queries[4], ['queryResult 4']);

        // check the cache only contains the query 1 3 and 4
        $queryHash = Cache::getInstance()->getQueryHash($queries[1]);
        $this->assertArrayHasKey($queryHash, $this->cacheArray);

        $queryHash = Cache::getInstance()->getQueryHash($queries[3]);
        $this->assertArrayHasKey($queryHash, $this->cacheArray);

        $queryHash = Cache::getInstance()->getQueryHash($queries[4]);
        $this->assertArrayHasKey($queryHash, $this->cacheArray);

        $queryHash = Cache::getInstance()->getQueryHash($queries[0]);
        $this->assertArrayNotHasKey($queryHash, $this->cacheArray);

        $queryHash = Cache::getInstance()->getQueryHash($queries[2]);
        $this->assertArrayNotHasKey($queryHash, $this->cacheArray);

        // 1 should have a counter set to 2
        $this->checkTableCacheMapCounter($queries[1], 2);

        // 3 should have a counter set to 3
        $this->checkTableCacheMapCounter($queries[3], 3);

        // 4 should have a counter set to 1
        $this->checkTableCacheMapCounter($queries[4], 1);
    }

    /**
     * When the cache is invalidated for a given table
     * Then all the associated queries should be invalidated,
     * AND if those queries are present into other table <=> query map (in case of a join for example)
     * Then the entries from those maps should be removed as well
     */
    public function testCacheInvalidation(): void
    {
        $queries = $this->selectDataProvider();
        foreach ($queries as $query) {
            Cache::getInstance()->setQuery($query, ['queryResult']);
        }

        Cache::getInstance()->setQuery('SELECT name FROM ps_confiture WHERE id = 1', ['queryResultExtra']);

        $tableMapKey = Cache::getInstance()->getTableMapCacheKey('ps_configuration');
        $invalidatedKeys = $this->cacheArray[$tableMapKey];

        $this->assertArrayHasKey($tableMapKey, $this->cacheArray);

        Cache::getInstance()->deleteQuery('SELECT name FROM ps_configuration WHERE id = 1');

        $this->assertArrayNotHasKey($tableMapKey, $this->cacheArray);

        foreach (array_keys($invalidatedKeys) as $invalidatedKey) {
            $this->assertArrayNotHasKey($invalidatedKey, $this->cacheArray);
        }

        $validTableMapKey = Cache::getInstance()->getTableMapCacheKey('ps_confiture');
        $this->assertArrayHasKey($validTableMapKey, $this->cacheArray);

        Cache::getInstance()->deleteQuery('SELECT name FROM ps_confiture WHERE id = 1');

        $this->assertArrayNotHasKey($validTableMapKey, $this->cacheArray);

        // now check invalidation why full deletion of entry from "other table"
        foreach ($queries as $query) {
            Cache::getInstance()->setQuery($query, ['queryResult']);
        }

        $tableMapKey = Cache::getInstance()->getTableMapCacheKey('ps_configuration');
        $invalidatedKeys = $this->cacheArray[$tableMapKey];

        $this->assertArrayHasKey($tableMapKey, $this->cacheArray);

        // all entries from both ps_configuration AND ps_confiture will be deleted
        Cache::getInstance()->deleteQuery('SELECT name FROM ps_configuration WHERE id = 1');

        $this->assertArrayNotHasKey($tableMapKey, $this->cacheArray);
        $otherTableMapKey = Cache::getInstance()->getTableMapCacheKey('ps_confiture');
        $this->assertArrayNotHasKey($otherTableMapKey, $this->cacheArray);
    }

    private function checkTableCacheMapCounter($query, $counter): void
    {
        $queryHash = Cache::getInstance()->getQueryHash($query);
        $tableLists = Cache::getInstance()->getTables($query);
        foreach ($tableLists as $table) {
            $tableCacheKey = Cache::getInstance()->getTableMapCacheKey($table);

            // check the table cache key is in the cache
            $this->assertArrayHasKey($tableCacheKey, $this->cacheArray);

            // check the query hash is in the table map
            $this->assertEquals($counter, $this->cacheArray[$tableCacheKey][$queryHash]['count']);
        }
    }

    // --- providers ---

    public function testWriteInvalidatesAQueryCachedByAnotherRequestAfterTheMapWasLoaded(): void
    {
        $requestA = Cache::getInstance();
        $requestB = $this->createCacheSharingTheArray();
        $queryA = 'SELECT 1 FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = 1';
        $queryB = 'SELECT 1 FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = 2';

        $requestA->setQuery($queryA, ['resultA']);
        $requestB->setQuery($queryB, ['resultB']);
        $requestA->deleteQuery('UPDATE `' . _DB_PREFIX_ . 'product` SET `active` = 1 WHERE `id_product` = 2');

        $this->assertArrayNotHasKey($requestA->getQueryHash($queryA), $this->cacheArray);
        $this->assertArrayNotHasKey($requestA->getQueryHash($queryB), $this->cacheArray);
    }

    public function testCachingAQueryKeepsTheQueriesAnotherRequestAddedToTheMap(): void
    {
        $requestA = Cache::getInstance();
        $requestB = $this->createCacheSharingTheArray();
        $table = _DB_PREFIX_ . 'product';
        $queries = [
            'SELECT 1 FROM `' . $table . '` WHERE `id_product` = 1',
            'SELECT 1 FROM `' . $table . '` WHERE `id_product` = 2',
            'SELECT 1 FROM `' . $table . '` WHERE `id_product` = 3',
        ];

        $requestA->setQuery($queries[0], ['result']);
        $requestB->setQuery($queries[1], ['result']);
        $requestA->setQuery($queries[2], ['result']);

        $tableMap = $this->cacheArray[$requestA->getTableMapCacheKey($table)];
        foreach ($queries as $query) {
            $this->assertArrayHasKey($requestA->getQueryHash($query), $tableMap);
        }
    }

    public function testQueryStatisticsKeepTheQueriesAnotherRequestAddedToTheMap(): void
    {
        $requestA = Cache::getInstance();
        $requestB = $this->createCacheSharingTheArray();
        $table = _DB_PREFIX_ . 'product';
        $queryA = 'SELECT 1 FROM `' . $table . '` WHERE `id_product` = 1';
        $queryB = 'SELECT 1 FROM `' . $table . '` WHERE `id_product` = 2';

        $requestA->setQuery($queryA, ['result']);
        $requestB->setQuery($queryB, ['result']);
        $requestA->incrementQueryCounter($queryA);
        $requestA->setQuery('SELECT 1 FROM `' . _DB_PREFIX_ . 'category` WHERE `id_category` = 1', ['result']);

        $tableMap = $this->cacheArray[$requestA->getTableMapCacheKey($table)];
        $this->assertArrayHasKey($requestA->getQueryHash($queryB), $tableMap);
        $this->assertSame(2, $tableMap[$requestA->getQueryHash($queryA)]['count']);
    }

    public function selectDataProvider(): array
    {
        $selectArray = [];

        for ($i = 0; $i <= 9; ++$i) {
            $selectArray[] = 'SELECT name FROM ps_configuration LEFT JOIN ps_confiture WHERE id = ' . $i;
        }

        return $selectArray;
    }
}

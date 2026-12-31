<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Configuration;
use Context;
use Search;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tag;
use Tests\Resources\DatabaseDump;

class SearchOrderingTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['tag', 'tag_count', 'product_tag'];

    private static int $idLang;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootKernel();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        self::$idLang = (int) Configuration::get('PS_LANG_DEFAULT');

        // Product 6 matches the tag twice and, like the other mugs, belongs to several categories
        Tag::addTags(self::$idLang, 6, 'gift,giftbox');
        Tag::addTags(self::$idLang, 7, 'gift');
        Tag::addTags(self::$idLang, 8, 'gift');
        Tag::addTags(self::$idLang, 19, 'gifted');
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
    }

    public function testFindSortsByRelevance(): void
    {
        $result = Search::find(self::$idLang, 'mug', 1, 100, 'position', 'desc', false, true, Context::getContext());

        $relevances = array_map('intval', array_column($result['result'], 'position'));
        $sorted = $relevances;
        rsort($sorted);
        $this->assertGreaterThan(1, count($relevances));
        $this->assertSame($sorted, $relevances);
    }

    public function testFindSortsByRequestedField(): void
    {
        $result = Search::find(self::$idLang, 'mug', 1, 100, 'name', 'desc', false, true, Context::getContext());

        $names = array_column($result['result'], 'name');
        $sorted = $names;
        usort($sorted, function (string $a, string $b): int {
            return strcasecmp($b, $a);
        });
        $this->assertGreaterThan(1, count($names));
        $this->assertSame($sorted, $names);
    }

    public function testFindPaginatesTheSortedResults(): void
    {
        $all = Search::find(self::$idLang, 'mug', 1, 100, 'name', 'asc', false, true, Context::getContext());
        $secondPage = Search::find(self::$idLang, 'mug', 2, 2, 'name', 'asc', false, true, Context::getContext());

        $this->assertSame(
            array_slice(array_column($all['result'], 'id_product'), 2, 2),
            array_column($secondPage['result'], 'id_product')
        );
    }

    public function testSearchTagReturnsEachProductOnce(): void
    {
        $result = Search::searchTag(self::$idLang, 'gift', false, 1, 100, 'pl.name', 'asc', false, Context::getContext());

        $ids = array_map('intval', array_column($result, 'id_product'));
        $sortedIds = $ids;
        sort($sortedIds);
        $this->assertSame([6, 7, 8, 19], $sortedIds);
        $this->assertSame(count($ids), Search::searchTag(self::$idLang, 'gift', true, 0, 10, false, false, false, Context::getContext()));

        $names = array_column($result, 'name');
        $sortedNames = $names;
        usort($sortedNames, 'strcasecmp');
        $this->assertSame($sortedNames, $names);
    }

    public function testSearchTagPaginatesTheSortedResults(): void
    {
        $all = Search::searchTag(self::$idLang, 'gift', false, 1, 100, 'pl.name', 'desc', false, Context::getContext());
        $secondPage = Search::searchTag(self::$idLang, 'gift', false, 2, 2, 'pl.name', 'desc', false, Context::getContext());

        $this->assertSame(
            array_slice(array_column($all, 'id_product'), 2, 2),
            array_column($secondPage, 'id_product')
        );
    }
}

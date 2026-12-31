<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Category;
use Configuration;
use Pack;
use Product;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Queries of the front office listings that group rows, which PostgreSQL only accepts when every selected column is grouped or aggregated.
 */
class FrontListingQueriesTest extends KernelTestCase
{
    private const HOME_CATEGORY_ID = 2;
    private const PRODUCT_WITH_COLORS_ID = 1;
    private const PACK_ID = 15;
    private const PACKED_COMBINATION_ID = 19;

    private int $idLang;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->idLang = (int) Configuration::get('PS_LANG_DEFAULT');
    }

    public function testGetSubCategoriesListsEachSubcategoryOnce(): void
    {
        $subCategories = (new Category(self::HOME_CATEGORY_ID))->getSubCategories($this->idLang);

        $ids = array_map('intval', array_column($subCategories, 'id_category'));
        $this->assertSame([3, 6, 9], $ids);
    }

    public function testGetAttributesColorListListsEachColorOnce(): void
    {
        $colors = Product::getAttributesColorList([self::PRODUCT_WITH_COLORS_ID]);

        $this->assertIsArray($colors);
        $attributeIds = array_column($colors[self::PRODUCT_WITH_COLORS_ID], 'id_attribute');
        $this->assertNotEmpty($attributeIds);
        $this->assertSame(array_unique($attributeIds), $attributeIds);
    }

    public function testPackItemsNameTheirCombination(): void
    {
        $items = Pack::getItems(self::PACK_ID, $this->idLang);
        $packedCombinations = array_filter($items, function (Product $item): bool {
            return (int) $item->id_pack_product_attribute === self::PACKED_COMBINATION_ID;
        });

        $this->assertCount(1, $packedCombinations);
        $this->assertStringContainsString('-', reset($packedCombinations)->name);
    }

    public function testPackItemTableNamesTheCombination(): void
    {
        $items = Pack::getItemTable(self::PACK_ID, $this->idLang);
        $packedCombinations = array_filter($items, function (array $item): bool {
            return (int) $item['id_product_attribute'] === self::PACKED_COMBINATION_ID;
        });

        $this->assertCount(1, $packedCombinations);
        $this->assertStringContainsString('-', reset($packedCombinations)['name']);
    }
}

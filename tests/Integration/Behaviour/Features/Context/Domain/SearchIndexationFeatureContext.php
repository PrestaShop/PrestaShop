<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Db;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Search\Command\SearchIndexationCommand;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationInvalidContextException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationProductNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Query\GetIndexedProductsCount;
use PrestaShop\PrestaShop\Core\Domain\Search\QueryResult\IndexedProductsCount;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Tests\Resources\DatabaseDump;

class SearchIndexationFeatureContext extends AbstractDomainFeatureContext
{
    private const NON_EXISTENT_SHOP_ID = 999;
    private const NON_EXISTENT_SHOP_GROUP_ID = 999;

    /**
     * @BeforeFeature @restore-search-index-before-feature
     *
     * @AfterFeature @restore-search-index-after-feature
     */
    public static function restoreSearchIndexTables(): void
    {
        DatabaseDump::restoreTables(['product', 'product_shop', 'search_index', 'search_word']);
    }

    /**
     * @When I mark all products as not indexed for search
     */
    public function markAllProductsAsNotIndexed(): void
    {
        Db::getInstance()->update('product', ['indexed' => 0]);
        Db::getInstance()->update('product_shop', ['indexed' => 0]);
    }

    /**
     * @When I add the missing products to the search index
     */
    public function addMissingProductsToIndex(): void
    {
        $this->getCommandBus()->handle(new SearchIndexationCommand(false, ShopConstraint::shop($this->getDefaultShopId())));
    }

    /**
     * @When I rebuild the search index
     */
    public function rebuildIndex(): void
    {
        $this->getCommandBus()->handle(new SearchIndexationCommand(true, ShopConstraint::shop($this->getDefaultShopId())));
    }

    /**
     * @Then no searchable product should be indexed in the default shop
     */
    public function assertNoProductIndexed(): void
    {
        $count = $this->getIndexedProductsCount($this->getDefaultShopId());

        Assert::assertGreaterThan(0, $count->getTotal(), 'Fixtures should contain searchable products');
        Assert::assertSame(0, $count->getIndexed());
    }

    /**
     * @Then all searchable products should be indexed in the default shop
     */
    public function assertAllProductsIndexed(): void
    {
        $count = $this->getIndexedProductsCount($this->getDefaultShopId());

        Assert::assertGreaterThan(0, $count->getTotal(), 'Fixtures should contain searchable products');
        Assert::assertSame($count->getTotal(), $count->getIndexed());
    }

    /**
     * @Then all searchable products should be indexed in all shops context
     */
    public function assertAllProductsIndexedInAllShopsContext(): void
    {
        $count = $this->getQueryBus()->handle(new GetIndexedProductsCount(ShopConstraint::allShops()));

        Assert::assertGreaterThan(0, $count->getTotal(), 'Fixtures should contain searchable products');
        Assert::assertSame($count->getTotal(), $count->getIndexed());
    }

    /**
     * @When I count the indexed products of a shop that does not exist
     */
    public function countForUnknownShop(): void
    {
        try {
            $this->getIndexedProductsCount(self::NON_EXISTENT_SHOP_ID);
        } catch (SearchIndexationShopNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I count the indexed products of a shop group that does not exist
     */
    public function countForUnknownShopGroup(): void
    {
        try {
            $this->getQueryBus()->handle(new GetIndexedProductsCount(ShopConstraint::shopGroup(self::NON_EXISTENT_SHOP_GROUP_ID)));
        } catch (SearchIndexationShopGroupNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I count the indexed products of a list of shops
     */
    public function countForShopList(): void
    {
        try {
            $this->getQueryBus()->handle(new GetIndexedProductsCount(ShopCollection::shops([$this->getDefaultShopId()])));
        } catch (SearchIndexationInvalidContextException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I rebuild the search index of a list of shops
     */
    public function rebuildIndexForShopList(): void
    {
        try {
            $this->getCommandBus()->handle(new SearchIndexationCommand(true, ShopCollection::shops([$this->getDefaultShopId()])));
        } catch (SearchIndexationInvalidContextException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I index the product with id :productId
     */
    public function indexProduct(string $productId): void
    {
        try {
            $this->getCommandBus()->handle(new SearchIndexationCommand(false, ShopConstraint::shop($this->getDefaultShopId()), (int) $productId));
        } catch (SearchIndexationProductNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the product with id :productId should be indexed in the default shop
     */
    public function assertProductIndexed(string $productId): void
    {
        Assert::assertSame(1, $this->getProductIndexedFlag((int) $productId));
    }

    /**
     * @Then the product with id :productId should not be indexed in the default shop
     */
    public function assertProductNotIndexed(string $productId): void
    {
        Assert::assertSame(0, $this->getProductIndexedFlag((int) $productId));
    }

    /**
     * @Then I should get an error that the shop of the search indexation was not found
     */
    public function assertShopNotFoundError(): void
    {
        $this->assertLastErrorIs(SearchIndexationShopNotFoundException::class);
    }

    /**
     * @Then I should get an error that the shop group of the search indexation was not found
     */
    public function assertShopGroupNotFoundError(): void
    {
        $this->assertLastErrorIs(SearchIndexationShopGroupNotFoundException::class);
    }

    /**
     * @Then I should get an error that the shop context of the search indexation is not supported
     */
    public function assertInvalidContextError(): void
    {
        $this->assertLastErrorIs(SearchIndexationInvalidContextException::class);
    }

    /**
     * @Then I should get an error that the product to index was not found
     */
    public function assertProductNotFoundError(): void
    {
        $this->assertLastErrorIs(SearchIndexationProductNotFoundException::class);
    }

    /**
     * @Then the default shop should have :count searchable products
     */
    public function assertSearchableProductsCount(string $count): void
    {
        Assert::assertSame((int) $count, $this->getIndexedProductsCount($this->getDefaultShopId())->getTotal());
    }

    private function getProductIndexedFlag(int $productId): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT indexed FROM ' . _DB_PREFIX_ . 'product_shop WHERE id_product = ' . $productId . ' AND id_shop = ' . $this->getDefaultShopId()
        );
    }

    private function getIndexedProductsCount(int $shopId): IndexedProductsCount
    {
        return $this->getQueryBus()->handle(new GetIndexedProductsCount(ShopConstraint::shop($shopId)));
    }
}

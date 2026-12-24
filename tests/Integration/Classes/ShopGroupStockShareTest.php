<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use AdminShopGroupController;
use Cache;
use Db;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Grid\Query\ProductCombinationQueryBuilder;
use PrestaShop\PrestaShop\Core\Search\Filters\ProductCombinationFilters;
use ReflectionClass;
use Shop;
use ShopGroup;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class ShopGroupStockShareTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['shop_group', 'stock_available'];

    protected function setUp(): void
    {
        parent::setUp();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        parent::tearDown();
    }

    public function testDisablingSharedStockKeepsExistingShopSettings(): void
    {
        self::bootKernel();
        $db = Db::getInstance();
        $shop = $db->getRow('SELECT s.id_shop, s.id_shop_group FROM ' . _DB_PREFIX_ . 'shop s
            INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_shop = s.id_shop AND ps.id_product = 1
            ORDER BY s.id_shop');
        self::assertNotFalse($shop);

        $group = new ShopGroup((int) $shop['id_shop_group']);
        $db->delete('stock_available', 'id_product = 1 AND id_product_attribute = 0 AND (
            (id_shop = ' . (int) $shop['id_shop'] . ' AND id_shop_group = 0)
            OR (id_shop = 0 AND id_shop_group = ' . (int) $group->id . ')
        )');
        $db->update('shop_group', ['share_stock' => 1], 'id_shop_group = ' . (int) $group->id);
        $db->insert('stock_available', [
            'id_product' => 1,
            'id_product_attribute' => 0,
            'id_shop' => 0,
            'id_shop_group' => (int) $group->id,
            'quantity' => 23,
            'out_of_stock' => 1,
            'location' => 'shared location',
        ]);
        $db->insert('stock_available', [
            'id_product' => 1,
            'id_product_attribute' => 0,
            'id_shop' => (int) $shop['id_shop'],
            'id_shop_group' => 0,
            'quantity' => 11,
            'out_of_stock' => 0,
            'location' => 'local location',
        ]);
        $existingShopStockId = (int) $db->Insert_ID();

        $group = new ShopGroup((int) $group->id);
        $group->share_stock = false;
        self::assertTrue($group->update());

        $shopStock = $db->getRow('SELECT * FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_product = 1 AND id_product_attribute = 0 AND id_shop = ' . (int) $shop['id_shop'] . ' AND id_shop_group = 0');
        self::assertNotFalse($shopStock);
        self::assertSame($existingShopStockId, (int) $shopStock['id_stock_available']);
        self::assertSame(0, (int) $shopStock['quantity']);
        self::assertSame(0, (int) $shopStock['out_of_stock']);
        self::assertSame('local location', $shopStock['location']);
        self::assertSame(0, (int) $db->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_product = 1 AND id_product_attribute = 0 AND id_shop = 0 AND id_shop_group = ' . (int) $group->id));

        $db->update('stock_available', ['quantity' => 7], 'id_stock_available = ' . (int) $shopStock['id_stock_available']);
        self::assertTrue($group->update());
        self::assertSame(7, (int) $db->getValue('SELECT quantity FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_stock_available = ' . (int) $shopStock['id_stock_available']));
    }

    public function testDisablingSharedStockRestoresCombinationInProductGrid(): void
    {
        self::bootKernel();
        $db = Db::getInstance();
        [$group, $shopId, $productId, $combinationId, $sharedStockId] = $this->createSharedCombinationStock($db);

        $group->share_stock = false;
        self::assertTrue($group->update());

        $filters = new ProductCombinationFilters(ShopConstraint::shop($shopId), [
            'filters' => ['product_id' => $productId],
        ]);
        $queryBuilder = self::getContainer()->get(ProductCombinationQueryBuilder::class);
        $combination = $queryBuilder->getSearchQueryBuilder($filters)
            ->andWhere('pas.id_product_attribute = :combinationId')
            ->setParameter('combinationId', $combinationId)
            ->executeQuery()
            ->fetchAssociative();

        self::assertNotFalse($combination);
        self::assertSame(0, (int) $combination['quantity']);
        self::assertSame(0, (int) $db->getValue(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'stock_available WHERE id_stock_available = ' . $sharedStockId
        ));
    }

    public function testFailedMigrationKeepsSharedQuantitiesAfterControllerCallback(): void
    {
        self::bootKernel();
        $db = Db::getInstance();
        [$group, $shopId, $productId, $combinationId, $sharedStockId] = $this->createSharedCombinationStock($db);

        // Fail the final write after the group flag and new shop stock rows have been written.
        /** @var Db&\PHPUnit\Framework\MockObject\MockObject $failingDb */
        $failingDb = $this->getMockBuilder(Db::getClass())
            ->setConstructorArgs([_DB_SERVER_, _DB_USER_, _DB_PASSWD_, _DB_NAME_])
            ->onlyMethods(['delete'])
            ->getMock();
        $failingDb->expects(self::once())->method('delete')
            ->with('stock_available', 'id_shop = 0 AND id_shop_group = ' . (int) $group->id)
            ->willReturn(false);

        Db::setInstanceForTesting($failingDb);
        try {
            $group->share_stock = false;
            self::assertFalse($group->update());
        } finally {
            Db::setInstanceForTesting($db);
        }

        // The legacy save flow calls afterUpdate() even when update() returns false.
        $controller = new ReflectionClass(AdminShopGroupController::class);
        $controller->getMethod('afterUpdate')->invoke($controller->newInstanceWithoutConstructor(), $group);

        self::assertSame(1, (int) $db->getValue(
            'SELECT share_stock FROM ' . _DB_PREFIX_ . 'shop_group WHERE id_shop_group = ' . (int) $group->id,
            false
        ));
        $sharedQuantity = $db->getValue(
            'SELECT quantity FROM ' . _DB_PREFIX_ . 'stock_available WHERE id_stock_available = ' . $sharedStockId,
            false
        );
        self::assertNotFalse($sharedQuantity, 'The shared stock row must survive the rollback.');
        self::assertSame(23, (int) $sharedQuantity);
        self::assertSame(0, (int) $db->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_product = ' . $productId . ' AND id_product_attribute = ' . $combinationId . '
                AND id_shop = ' . $shopId . ' AND id_shop_group = 0', false));
    }

    public function testSavingAGroupAlreadySharingItsStockKeepsTheSharedQuantities(): void
    {
        self::bootKernel();
        $db = Db::getInstance();
        [$group, $shopId, $productId, $combinationId, $sharedStockId] = $this->createSharedCombinationStock($db);
        // Shop-level row left by a version that did not migrate the stock when the sharing was enabled.
        $this->insertShopStock($db, $productId, $combinationId, $shopId, 0);
        $withoutSharedRow = $db->getRow('SELECT id_product, id_product_attribute FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_shop = ' . $shopId . ' AND id_product_attribute <> ' . $combinationId . ' ORDER BY id_stock_available');
        self::assertNotFalse($withoutSharedRow);

        $this->submitSharedStock($group);

        self::assertSame(23, (int) $db->getValue(
            'SELECT quantity FROM ' . _DB_PREFIX_ . 'stock_available WHERE id_stock_available = ' . $sharedStockId,
            false
        ));
        self::assertSame(0, $this->countShopStocks($db, $shopId));
        self::assertSame(1, (int) $db->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_product = ' . (int) $withoutSharedRow['id_product'] . '
                AND id_product_attribute = ' . (int) $withoutSharedRow['id_product_attribute'] . '
                AND id_shop = 0 AND id_shop_group = ' . (int) $group->id, false));
    }

    public function testEnablingSharedStockResetsTheQuantities(): void
    {
        self::bootKernel();
        $db = Db::getInstance();
        // The shared row of an earlier sharing period must not bring its quantity back.
        [$group, $shopId, $productId, $combinationId] = $this->createSharedCombinationStock($db);
        $this->insertShopStock($db, $productId, $combinationId, $shopId, 11);
        self::assertTrue($db->update('shop_group', ['share_stock' => 0], 'id_shop_group = ' . (int) $group->id));
        Cache::clean('objectmodel_ShopGroup_*');

        $this->submitSharedStock($group);

        self::assertSame(0, $this->countShopStocks($db, $shopId));
        self::assertSame('0', (string) $db->getValue('SELECT SUM(quantity) FROM ' . _DB_PREFIX_ . 'stock_available
            WHERE id_shop = 0 AND id_shop_group = ' . (int) $group->id, false));
    }

    private function submitSharedStock(ShopGroup $group): void
    {
        $post = $_POST;
        $shopContext = Shop::getContext();
        $shopContextId = Shop::getContextShopID() ?? Shop::getContextShopGroupID();
        $_POST = ['id_shop_group' => (int) $group->id, 'name' => $group->name, 'share_stock' => 1];
        try {
            $controller = new AdminShopGroupController();
            self::assertInstanceOf(ShopGroup::class, $controller->processUpdate());
        } finally {
            $_POST = $post;
            // The back office controller selects its own shop context: the next tests must not inherit it
            Shop::setContext($shopContext, $shopContextId);
        }
    }

    private function insertShopStock(Db $db, int $productId, int $combinationId, int $shopId, int $quantity): void
    {
        self::assertTrue($db->insert('stock_available', [
            'id_product' => $productId,
            'id_product_attribute' => $combinationId,
            'id_shop' => $shopId,
            'id_shop_group' => 0,
            'quantity' => $quantity,
        ]));
    }

    private function countShopStocks(Db $db, int $shopId): int
    {
        return (int) $db->getValue('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'stock_available WHERE id_shop = ' . $shopId, false);
    }

    private function createSharedCombinationStock(Db $db): array
    {
        $combination = $db->getRow('SELECT s.id_shop, s.id_shop_group, pas.id_product, pas.id_product_attribute
            FROM ' . _DB_PREFIX_ . 'product_attribute_shop pas
            INNER JOIN ' . _DB_PREFIX_ . 'shop s ON s.id_shop = pas.id_shop
            ORDER BY s.id_shop, pas.id_product_attribute');
        self::assertNotFalse($combination);

        $shopId = (int) $combination['id_shop'];
        $groupId = (int) $combination['id_shop_group'];
        $productId = (int) $combination['id_product'];
        $combinationId = (int) $combination['id_product_attribute'];

        self::assertTrue($db->update('shop_group', ['share_stock' => 1], 'id_shop_group = ' . $groupId));
        self::assertTrue($db->delete('stock_available', 'id_product = ' . $productId . '
            AND id_product_attribute = ' . $combinationId . ' AND (
                (id_shop = ' . $shopId . ' AND id_shop_group = 0)
                OR (id_shop = 0 AND id_shop_group = ' . $groupId . ')
            )'));
        self::assertTrue($db->insert('stock_available', [
            'id_product' => $productId,
            'id_product_attribute' => $combinationId,
            'id_shop' => 0,
            'id_shop_group' => $groupId,
            'quantity' => 23,
        ]));
        $sharedStockId = (int) $db->Insert_ID();
        self::assertGreaterThan(0, $sharedStockId);

        return [new ShopGroup($groupId), $shopId, $productId, $combinationId, $sharedStockId];
    }
}

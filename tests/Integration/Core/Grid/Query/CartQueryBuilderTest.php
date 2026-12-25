<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Domain\Cart\CartStatus;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Grid\Query\CartQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreContextCheckerInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\CartFilter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CartQueryBuilderTest extends KernelTestCase
{
    private const SHOP_ID = 1;
    private const CARRIER_ID = 1;
    private const CUSTOMER_LASTNAME = 'Zzcartgrid';
    private const ONLINE_GUEST_ID = 999001;
    private const OFFLINE_GUEST_ID = 999002;
    private const CART_DATE = '2001-02-03';

    private Connection $connection;
    private string $dbPrefix;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * The count query leaves out the joins that no filter reads. Whatever the filters, it must keep
     * returning the number of carts that the search query finds.
     *
     * @dataProvider getFilters
     *
     * @param array<string, mixed> $filters
     * @param string[] $expectedCarts
     */
    public function testCountMatchesTheCartsFound(array $filters, array $expectedCarts): void
    {
        $carts = $this->insertCarts();
        // The carts of the fixtures are left out, so that the expected result is known.
        $filters += ['date_add' => ['from' => self::CART_DATE, 'to' => self::CART_DATE]];
        if (isset($filters['id_order'])) {
            $filters['id_order'] = $this->insertOrder($carts['ordered']);
        }

        foreach ([true, false] as $isSingleShopContext) {
            $queryBuilder = $this->createQueryBuilder($isSingleShopContext);
            $criteria = $this->createSearchCriteria($filters);

            $foundIds = array_map('intval', array_column(
                $queryBuilder->getSearchQueryBuilder($criteria)->executeQuery()->fetchAllAssociative(),
                'id_cart'
            ));
            $expectedIds = array_values(array_intersect_key($carts, array_flip($expectedCarts)));

            $this->assertEqualsCanonicalizing($expectedIds, array_values(array_unique($foundIds)));
            $this->assertSame(
                count($expectedIds),
                (int) $queryBuilder->getCountQueryBuilder($criteria)->executeQuery()->fetchOne()
            );
        }
    }

    public static function getFilters(): iterable
    {
        yield 'only the date' => [[], ['ordered', 'abandoned']];
        yield 'order' => [['id_order' => true], ['ordered']];
        yield 'ordered' => [['status' => CartStatus::ORDERED], ['ordered']];
        yield 'abandoned' => [['status' => CartStatus::ABANDONED_CART], ['abandoned']];
        yield 'customer' => [['customer_name' => self::CUSTOMER_LASTNAME], ['ordered']];
        yield 'carrier' => [['carrier_name' => ''], ['ordered']];
        yield 'online' => [['customer_online' => 1], ['ordered']];
        yield 'offline' => [['customer_online' => 0], ['abandoned']];
        yield 'several filters' => [['status' => CartStatus::ORDERED, 'customer_name' => self::CUSTOMER_LASTNAME], ['ordered']];
        yield 'filters without a common cart' => [['status' => CartStatus::ABANDONED_CART, 'customer_online' => 1], []];
    }

    /**
     * @dataProvider getFiltersWithJoins
     *
     * @param array<string, mixed> $filters
     * @param string[] $expectedJoins
     */
    public function testCountOnlyJoinsTheTablesThatTheFiltersRead(array $filters, array $expectedJoins): void
    {
        $sql = $this->createQueryBuilder(true)
            ->getCountQueryBuilder($this->createSearchCriteria($filters))
            ->getSQL();

        $joins = array_filter(
            ['carrier', 'orders', 'customer', 'connections'],
            fn (string $table): bool => 1 === preg_match('/\b' . $this->dbPrefix . $table . '\b/', $sql)
        );

        $this->assertSame($expectedJoins, array_values($joins));
    }

    public static function getFiltersWithJoins(): iterable
    {
        yield 'no filter' => [[], []];
        yield 'cart columns' => [['id_cart' => 1, 'date_add' => ['from' => self::CART_DATE]], []];
        yield 'order' => [['id_order' => 1], ['orders']];
        yield 'status' => [['status' => CartStatus::ORDERED], ['orders']];
        yield 'customer' => [['customer_name' => 'doe'], ['customer']];
        yield 'carrier' => [['carrier_name' => 'click'], ['carrier']];
        yield 'online' => [['customer_online' => 0], ['connections']];
        yield 'several filters' => [['status' => CartStatus::ORDERED, 'carrier_name' => 'click'], ['carrier', 'orders']];
    }

    /**
     * @return array<string, int>
     */
    private function insertCarts(): array
    {
        $this->connection->insert($this->dbPrefix . 'customer', [
            'id_gender' => 0,
            'firstname' => 'John',
            'lastname' => self::CUSTOMER_LASTNAME,
            'email' => 'cart-grid@test.invalid',
            'passwd' => 'cart-grid-test',
            'date_add' => self::CART_DATE,
            'date_upd' => self::CART_DATE,
        ]);
        $customerId = (int) $this->connection->lastInsertId();

        $this->connection->insert($this->dbPrefix . 'connections', [
            'id_guest' => self::ONLINE_GUEST_ID,
            'id_page' => 1,
            // The query builder compares it with the time of PHP, not with the one of the database.
            'date_add' => date('Y-m-d H:i:s'),
        ]);

        $carts = [
            'ordered' => $this->insertCart($customerId, self::CARRIER_ID, self::ONLINE_GUEST_ID),
            'abandoned' => $this->insertCart(0, 0, self::OFFLINE_GUEST_ID),
        ];
        // Two orders from the same cart: it is found twice, but has to be counted once.
        $this->insertOrder($carts['ordered']);
        $this->insertOrder($carts['ordered']);

        return $carts;
    }

    private function insertCart(int $customerId, int $carrierId, int $guestId): int
    {
        $this->connection->insert($this->dbPrefix . 'cart', [
            'id_shop' => self::SHOP_ID,
            'id_carrier' => $carrierId,
            'delivery_option' => '',
            'id_lang' => 1,
            'id_address_delivery' => 0,
            'id_address_invoice' => 0,
            'id_currency' => 1,
            'id_customer' => $customerId,
            'id_guest' => $guestId,
            'date_add' => self::CART_DATE . ' 12:00:00',
            'date_upd' => self::CART_DATE . ' 12:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertOrder(int $cartId): int
    {
        $this->connection->insert($this->dbPrefix . 'orders', [
            'id_shop' => self::SHOP_ID,
            'id_carrier' => 0,
            'id_lang' => 1,
            'id_customer' => 0,
            'id_cart' => $cartId,
            'id_currency' => 1,
            'id_address_delivery' => 0,
            'id_address_invoice' => 0,
            'current_state' => 1,
            'payment' => 'Test payment',
            'invoice_date' => self::CART_DATE,
            'delivery_date' => self::CART_DATE,
            'date_add' => self::CART_DATE,
            'date_upd' => self::CART_DATE,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createQueryBuilder(bool $isSingleShopContext): CartQueryBuilder
    {
        $multistoreContextChecker = $this->createMock(MultistoreContextCheckerInterface::class);
        $multistoreContextChecker->method('isSingleShopContext')->willReturn($isSingleShopContext);
        $multistoreContextChecker->method('isGroupShopContext')->willReturn(false);

        return new CartQueryBuilder(
            $this->connection,
            $this->dbPrefix,
            new DoctrineSearchCriteriaApplicator(),
            $multistoreContextChecker
        );
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function createSearchCriteria(array $filters): CartFilter
    {
        return new CartFilter(
            ShopConstraint::shop(self::SHOP_ID),
            ['filters' => $filters] + CartFilter::getDefaults()
        );
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Entity\Repository;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\StockManager;
use PrestaShopBundle\Api\QueryStockParamsCollection;
use PrestaShopBundle\Entity\Repository\StockRepository;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class StockRepositoryTest extends KernelTestCase
{
    private const BOGUS_RESERVED_QUANTITY = 999;

    private Connection $connection;
    private string $dbPrefix;
    private StockRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->repository = self::getContainer()->get('prestashop.core.api.stock.repository');
    }

    /**
     * Only the products the page displays are refreshed; every other row is left alone.
     */
    public function testOnlyTheDisplayedProductsAreRefreshed(): void
    {
        $this->setReservedQuantityEverywhere(self::BOGUS_RESERVED_QUANTITY);

        $rows = $this->repository->getData(
            (new QueryStockParamsCollection())->fromArray(['page_size' => 1, 'page_index' => 1])
        );

        $this->assertCount(1, $rows, 'The fixture needs exactly one row on the page.');
        $displayedProductId = (int) $rows[0]['product_id'];

        $stillBogus = $this->productIdsWithReservedQuantity(self::BOGUS_RESERVED_QUANTITY);

        // The displayed product was refreshed...
        $this->assertNotContains($displayedProductId, $stillBogus);
        // ...and it is the only one.
        $this->assertGreaterThan(
            0,
            count($stillBogus),
            'Every product was refreshed, so the update was not scoped to the page.'
        );
    }

    /**
     * The rows are fetched before the refresh runs, so the refreshed values have to be read back
     * into them - otherwise the grid keeps showing the quantities as they were on the previous load.
     */
    public function testTheRefreshedValuesReachTheReturnedRows(): void
    {
        $this->setReservedQuantityEverywhere(self::BOGUS_RESERVED_QUANTITY);

        $rows = $this->repository->getData(
            (new QueryStockParamsCollection())->fromArray(['page_size' => 1, 'page_index' => 1])
        );

        $this->assertNotSame(
            self::BOGUS_RESERVED_QUANTITY,
            (int) $rows[0]['product_reserved_quantity'],
            'The row still carries the value stored before the refresh.'
        );
        $this->assertSame(
            $this->storedReservedQuantity((int) $rows[0]['product_id'], (int) $rows[0]['combination_id']),
            (int) $rows[0]['product_reserved_quantity']
        );
    }

    /**
     * Sorted on the physical quantity, a page must not be ordered on values an earlier page repaired.
     */
    public function testPagesSortedOnThePhysicalQuantityDoNotRepeatRows(): void
    {
        // Unique real values, stored physical quantities in the reverse order
        $this->connection->executeStatement(
            'UPDATE ' . $this->dbPrefix . 'stock_available
             SET reserved_quantity = 0, quantity = id_stock_available, physical_quantity = 1000000 - id_stock_available'
        );

        $seen = [];
        for ($pageIndex = 1; $pageIndex <= 200; ++$pageIndex) {
            $rows = $this->repository->getData(
                (new QueryStockParamsCollection())->fromArray([
                    'page_size' => 5,
                    'page_index' => $pageIndex,
                    'order' => 'physical_quantity',
                ])
            );
            foreach ($rows as $row) {
                $seen[] = $row['product_id'] . '-' . $row['combination_id'];
            }
            if (count($rows) < 5) {
                break;
            }
        }

        $this->assertGreaterThan(5, count($seen), 'The fixture needs more than one page.');
        $this->assertSame(array_unique($seen), $seen);
    }

    /**
     * A stock edit completing while the page is repaired must not leave the row with quantities of two moments.
     */
    public function testTheReturnedRowsCarryTheAvailableQuantityOfTheRepairedStock(): void
    {
        $connection = $this->connection;
        $stockTable = $this->dbPrefix . 'stock_available';
        // Stands for another request adding 5 units right after the repair pass of the product
        $stockManager = new class($connection, $stockTable) extends StockManager {
            public function __construct(private Connection $connection, private string $stockTable)
            {
            }

            public function updatePhysicalProductQuantity($shopId, $errorState, $cancellationState, $idProduct = null, $idOrder = null)
            {
                $updated = parent::updatePhysicalProductQuantity($shopId, $errorState, $cancellationState, $idProduct, $idOrder);
                $this->connection->executeStatement(
                    'UPDATE ' . $this->stockTable . ' SET quantity = quantity + 5, physical_quantity = physical_quantity + 5
                     WHERE id_product = :productId',
                    ['productId' => (int) $idProduct]
                );

                return $updated;
            }
        };
        (new ReflectionProperty(StockRepository::class, 'stockManager'))->setValue($this->repository, $stockManager);

        $rows = $this->repository->getData(
            (new QueryStockParamsCollection())->fromArray(['page_size' => 1, 'page_index' => 1])
        );

        $stored = $this->connection->executeQuery(
            'SELECT quantity, physical_quantity, reserved_quantity FROM ' . $stockTable . '
             WHERE id_product = :productId AND id_product_attribute = :combinationId',
            ['productId' => (int) $rows[0]['product_id'], 'combinationId' => (int) $rows[0]['combination_id']]
        )->fetchAssociative();

        $this->assertSame(
            [(int) $stored['quantity'], (int) $stored['physical_quantity'], (int) $stored['reserved_quantity']],
            [(int) $rows[0]['product_available_quantity'], (int) $rows[0]['product_physical_quantity'], (int) $rows[0]['product_reserved_quantity']]
        );
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(['stock_available']);
        parent::tearDown();
    }

    private function setReservedQuantityEverywhere(int $quantity): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . $this->dbPrefix . 'stock_available SET reserved_quantity = :quantity',
            ['quantity' => $quantity]
        );
    }

    /**
     * @return int[]
     */
    private function productIdsWithReservedQuantity(int $quantity): array
    {
        return array_map('intval', $this->connection->executeQuery(
            'SELECT DISTINCT id_product FROM ' . $this->dbPrefix . 'stock_available WHERE reserved_quantity = :quantity',
            ['quantity' => $quantity]
        )->fetchFirstColumn());
    }

    private function storedReservedQuantity(int $productId, int $combinationId): int
    {
        return (int) $this->connection->executeQuery(
            'SELECT reserved_quantity FROM ' . $this->dbPrefix . 'stock_available
             WHERE id_product = :productId AND id_product_attribute = :combinationId',
            ['productId' => $productId, 'combinationId' => $combinationId]
        )->fetchOne();
    }
}

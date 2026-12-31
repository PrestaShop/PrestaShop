<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Grid\Query\CreditSlipQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CreditSlipQueryBuilderTest extends KernelTestCase
{
    private const CONTEXT_SHOP_ID = 1;

    private Connection $connection;
    private string $dbPrefix;
    private CreditSlipQueryBuilder $queryBuilder;
    private int $firstSlipId;
    private int $secondSlipId;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->queryBuilder = new CreditSlipQueryBuilder(
            $this->connection,
            $this->dbPrefix,
            new DoctrineSearchCriteriaApplicator(),
            [self::CONTEXT_SHOP_ID]
        );

        $this->connection->beginTransaction();
        $this->firstSlipId = $this->insertCreditSlip(1, '2024-02-20 15:30:00');
        $this->secondSlipId = $this->insertCreditSlip(2, '2024-01-10 10:00:00');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * The Admin API uses one name per field, to filter and to sort: each name must work for both.
     *
     * @dataProvider provideColumnNames
     */
    public function testColumnNameIsUsableToFilterAndToSort(string $columnName, callable $filterValue, bool $firstSlipIsLowest): void
    {
        $this->assertSame([$this->firstSlipId], $this->fetchIds([$columnName => $filterValue($this->firstSlipId)]));

        $ascendingIds = $firstSlipIsLowest ? [$this->firstSlipId, $this->secondSlipId] : [$this->secondSlipId, $this->firstSlipId];
        $this->assertSame($ascendingIds, $this->fetchIds([], $columnName, 'asc'));
        $this->assertSame(array_reverse($ascendingIds), $this->fetchIds([], $columnName, 'desc'));
    }

    public static function provideColumnNames(): iterable
    {
        yield 'credit slip id' => ['id_order_slip', static fn (int $slipId): int => $slipId, true];
        yield 'order id' => ['id_order', static fn (int $slipId): int => 1, true];
        yield 'issue date' => ['date_add', static fn (int $slipId): array => ['from' => '2024-02-01', 'to' => '2024-02-28'], false];
    }

    public function testBackOfficeFilterNames(): void
    {
        $this->assertSame([$this->secondSlipId], $this->fetchIds(['id_credit_slip' => $this->secondSlipId]));
        $this->assertSame([$this->secondSlipId], $this->fetchIds(['date_issued' => ['from' => '2024-01-01', 'to' => '2024-01-31']]));
    }

    /**
     * @return int[]
     */
    private function fetchIds(array $filters, string $orderBy = 'id_order_slip', string $orderWay = 'asc'): array
    {
        $rows = $this->queryBuilder
            ->getSearchQueryBuilder(new SearchCriteria($filters, $orderBy, $orderWay, 0, 50))
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map('intval', array_column($rows, 'id_order_slip'));
    }

    private function insertCreditSlip(int $orderId, string $date): int
    {
        $this->connection->insert($this->dbPrefix . 'order_slip', [
            'conversion_rate' => 1,
            'id_customer' => 1,
            'id_order' => $orderId,
            'shipping_cost' => 0,
            'amount' => 0,
            'shipping_cost_amount' => 0,
            'partial' => 0,
            'date_add' => $date,
            'date_upd' => $date,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerCartQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerOrderQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicatorInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

class CustomerGridQueryBuilderCurrencyTest extends TestCase
{
    private const DB_PREFIX = 'ps_';

    public function testCustomerCartsSelectTheCurrencyOfEachCart(): void
    {
        $queryBuilder = new CustomerCartQueryBuilder(
            $this->createConnection(),
            self::DB_PREFIX,
            $this->createSearchCriteriaApplicator()
        );

        $this->assertCurrencyIsSelected(
            $queryBuilder->getSearchQueryBuilder($this->createSearchCriteria()),
            'c',
            'c.`id_currency` = cur.`id_currency`'
        );
        $this->assertCurrencyIsNotJoined($queryBuilder->getCountQueryBuilder($this->createSearchCriteria()), 'c');
    }

    public function testCustomerOrdersSelectTheCurrencyOfEachOrder(): void
    {
        $queryBuilder = new CustomerOrderQueryBuilder(
            $this->createConnection(),
            self::DB_PREFIX,
            $this->createSearchCriteriaApplicator(),
            1,
            [1]
        );

        $this->assertCurrencyIsSelected(
            $queryBuilder->getSearchQueryBuilder($this->createSearchCriteria()),
            'o',
            'o.`id_currency` = cur.`id_currency`'
        );
        $this->assertCurrencyIsNotJoined($queryBuilder->getCountQueryBuilder($this->createSearchCriteria()), 'o');
    }

    private function assertCurrencyIsSelected(QueryBuilder $qb, string $fromAlias, string $joinCondition): void
    {
        $this->assertStringContainsString('cur.`iso_code` AS currency_iso_code', implode(', ', $qb->getQueryPart('select')));
        $this->assertContains(
            [
                'joinType' => 'left',
                'joinTable' => self::DB_PREFIX . 'currency',
                'joinAlias' => 'cur',
                'joinCondition' => $joinCondition,
            ],
            $qb->getQueryPart('join')[$fromAlias]
        );
    }

    private function assertCurrencyIsNotJoined(QueryBuilder $qb, string $fromAlias): void
    {
        $this->assertNotContains(
            self::DB_PREFIX . 'currency',
            array_column($qb->getQueryPart('join')[$fromAlias] ?? [], 'joinTable')
        );
    }

    private function createSearchCriteria(): SearchCriteriaInterface
    {
        $searchCriteria = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteria->method('getFilters')->willReturn([]);

        return $searchCriteria;
    }

    private function createConnection(): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->method('createQueryBuilder')
            ->willReturnCallback(function (): QueryBuilder {
                $queryConnection = $this->createMock(Connection::class);
                $queryConnection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

                return new QueryBuilder($queryConnection);
            });

        return $connection;
    }

    private function createSearchCriteriaApplicator(): DoctrineSearchCriteriaApplicatorInterface
    {
        $applicator = $this->createMock(DoctrineSearchCriteriaApplicatorInterface::class);
        $applicator->method('applyPagination')->willReturnSelf();
        $applicator->method('applySorting')->willReturnSelf();

        return $applicator;
    }
}

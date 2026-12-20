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
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Grid\Query\CartQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerCartQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicatorInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\ShopSearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreContextCheckerInterface;

class CartQueryBuilderTest extends TestCase
{
    private const DB_PREFIX = 'ps_';

    public function testCartsGridSelectsTheCurrencyOfEachCart(): void
    {
        $searchCriteria = $this->createMock(ShopSearchCriteriaInterface::class);
        $searchCriteria->method('getFilters')->willReturn([]);
        $searchCriteria->method('getShopConstraint')->willReturn(ShopConstraint::allShops());

        $queryBuilder = new CartQueryBuilder(
            $this->createConnection(),
            self::DB_PREFIX,
            $this->createSearchCriteriaApplicator(),
            $this->createMock(MultistoreContextCheckerInterface::class)
        );

        $this->assertCurrencyIsSelected($queryBuilder->getSearchQueryBuilder($searchCriteria));
        $this->assertCurrencyIsNotJoined($queryBuilder->getCountQueryBuilder($searchCriteria));
    }

    public function testCustomerCartsGridSelectsTheCurrencyOfEachCart(): void
    {
        $searchCriteria = $this->createMock(SearchCriteriaInterface::class);
        $searchCriteria->method('getFilters')->willReturn([]);

        $queryBuilder = new CustomerCartQueryBuilder(
            $this->createConnection(),
            self::DB_PREFIX,
            $this->createSearchCriteriaApplicator()
        );

        $this->assertCurrencyIsSelected($queryBuilder->getSearchQueryBuilder($searchCriteria));
        $this->assertCurrencyIsNotJoined($queryBuilder->getCountQueryBuilder($searchCriteria));
    }

    private function assertCurrencyIsSelected(QueryBuilder $qb): void
    {
        $this->assertContains('cur.`iso_code` AS currency_iso_code', $qb->getQueryPart('select'));
        $this->assertContains(
            [
                'joinType' => 'left',
                'joinTable' => self::DB_PREFIX . 'currency',
                'joinAlias' => 'cur',
                'joinCondition' => 'c.`id_currency` = cur.`id_currency`',
            ],
            $qb->getQueryPart('join')['c']
        );
    }

    private function assertCurrencyIsNotJoined(QueryBuilder $qb): void
    {
        $this->assertNotContains(
            self::DB_PREFIX . 'currency',
            array_column($qb->getQueryPart('join')['c'] ?? [], 'joinTable')
        );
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
        $applicator->method('applyDeterministicSorting')->willReturnSelf();

        return $applicator;
    }
}

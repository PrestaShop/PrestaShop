<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Grid\Query\CountryQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CountryQueryBuilderTest extends KernelTestCase
{
    private const CONTEXT_LANG_ID = 1;
    private const CONTEXT_SHOP_ID = 1;

    private Connection $connection;
    private string $dbPrefix;
    private CountryQueryBuilder $queryBuilder;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->queryBuilder = new CountryQueryBuilder(
            $this->connection,
            $this->dbPrefix,
            new DoctrineSearchCriteriaApplicator(),
            [self::CONTEXT_SHOP_ID],
            self::CONTEXT_LANG_ID
        );
    }

    /**
     * Deleting a zone sets id_zone = 0 on its countries (Zone::delete()). They must stay in the
     * countries grid, or they can no longer be edited and moved to another zone.
     */
    public function testCountriesWithoutAZoneAreListed(): void
    {
        $countryId = (int) $this->connection->fetchOne(
            'SELECT id_country FROM ' . $this->dbPrefix . 'country WHERE iso_code = :iso',
            ['iso' => 'PL']
        );
        $this->assertGreaterThan(0, $countryId);
        $zoneId = (int) $this->connection->fetchOne(
            'SELECT id_zone FROM ' . $this->dbPrefix . 'country WHERE id_country = :id',
            ['id' => $countryId]
        );

        $this->connection->update($this->dbPrefix . 'country', ['id_zone' => 0], ['id_country' => $countryId]);
        try {
            $criteria = $this->createSearchCriteria(['id_country' => $countryId]);
            $rows = $this->queryBuilder->getSearchQueryBuilder($criteria)->executeQuery()->fetchAllAssociative();

            $this->assertCount(1, $rows);
            $this->assertSame($countryId, (int) $rows[0]['id_country']);
            $this->assertNull($rows[0]['zone_name']);
            $this->assertSame(1, (int) $this->queryBuilder->getCountQueryBuilder($criteria)->executeQuery()->fetchOne());
        } finally {
            $this->connection->update($this->dbPrefix . 'country', ['id_zone' => $zoneId], ['id_country' => $countryId]);
        }
    }

    private function createSearchCriteria(array $filters): SearchCriteriaInterface
    {
        $criteria = $this->createMock(SearchCriteriaInterface::class);
        $criteria->method('getFilters')->willReturn($filters);
        $criteria->method('getOrderBy')->willReturn('id_country');
        $criteria->method('getOrderWay')->willReturn('asc');
        $criteria->method('getOffset')->willReturn(0);
        $criteria->method('getLimit')->willReturn(50);

        return $criteria;
    }
}

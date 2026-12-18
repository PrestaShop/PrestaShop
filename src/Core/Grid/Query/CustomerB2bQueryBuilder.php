<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Grid\Query\Filter\DoctrineFilterApplicatorInterface;
use PrestaShop\PrestaShop\Core\Grid\Query\Filter\SqlFilters;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

final class CustomerB2bQueryBuilder extends AbstractDoctrineQueryBuilder
{
    public function __construct(
        Connection $connection,
        string $dbPrefix,
        private readonly DoctrineSearchCriteriaApplicatorInterface $searchCriteriaApplicator,
        private readonly DoctrineFilterApplicatorInterface $filterApplicator,
        private readonly ShopContext $shopContext,
        private readonly LanguageContext $languageContext,
    ) {
        parent::__construct($connection, $dbPrefix);
    }

    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $qb = $this
            ->getBaseQueryBuilder($searchCriteria->getFilters())
            ->select('cb.id_customer_b2b, cb.status, c.id_customer, gl.name AS social_title')
            ->addSelect('c.firstname, c.lastname, c.email, c.active')
            ->addSelect('MIN(COALESCE(rl.name, r.role)) AS role, COUNT(DISTINCT link.id_role) > 1 AS has_multiple_roles')
            ->addSelect($this->getDisplayedLinkValue('be.name') . ' AS company')
            ->addSelect($this->getDisplayedLinkValue('s.name') . ' AS shop_name')
            ->leftJoin(
                'c',
                $this->dbPrefix . 'gender_lang',
                'gl',
                'gl.id_gender = c.id_gender AND gl.id_lang = :languageId',
            )
            ->leftJoin(
                'link',
                $this->dbPrefix . 'b2b_role',
                'r',
                'r.id_role = link.id_role',
            )
            ->leftJoin(
                'r',
                $this->dbPrefix . 'b2b_role_lang',
                'rl',
                'rl.id_role = r.id_role AND rl.id_lang = :languageId',
            )
            ->groupBy('cb.id_customer_b2b')
            ->setParameter('languageId', $this->languageContext->getId());

        $this->applySorting($searchCriteria, $qb);
        $this->searchCriteriaApplicator
            ->applyDeterministicSorting($searchCriteria, $qb, 'cb', 'id_customer_b2b')
            ->applyPagination($searchCriteria, $qb);

        return $qb;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        return $this
            ->getBaseQueryBuilder($searchCriteria->getFilters())
            ->select('COUNT(DISTINCT cb.id_customer_b2b)');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function getBaseQueryBuilder(array $filters): QueryBuilder
    {
        $existingBusinessEntityIds = $this->connection
            ->createQueryBuilder()
            ->select('id_business_entity')
            ->from($this->dbPrefix . 'business_entity')
            ->where('deleted = 0')
            ->getSQL();

        $qb = $this->connection
            ->createQueryBuilder()
            ->from($this->dbPrefix . 'customer_b2b', 'cb')
            ->innerJoin('cb', $this->dbPrefix . 'customer', 'c', 'c.id_customer = cb.id_customer')
            ->leftJoin(
                'cb',
                $this->dbPrefix . 'business_entity_customer_b2b',
                'link',
                \sprintf('link.id_customer_b2b = cb.id_customer_b2b AND link.id_business_entity IN (%s)', $existingBusinessEntityIds),
            )
            ->leftJoin(
                'link',
                $this->dbPrefix . 'business_entity',
                'be',
                'be.id_business_entity = link.id_business_entity',
            )
            // a customer without an existing business entity is listed in their own shop
            ->leftJoin('be', $this->dbPrefix . 'shop', 's', 's.id_shop = COALESCE(be.id_shop, c.id_shop)')
            ->where('c.deleted = 0');

        $this->applyShopContextFilter($qb);
        $this->applyFilters($qb, $filters);

        return $qb;
    }

    private function applyShopContextFilter(QueryBuilder $qb): void
    {
        if ($this->shopContext->isSingleShopContext()) {
            $qb
                ->andWhere('s.id_shop = :contextShopId')
                ->setParameter('contextShopId', $this->shopContext->getId());
        } elseif ($this->shopContext->isShopGroupContext()) {
            $qb
                ->andWhere('s.id_shop_group = :contextShopGroupId')
                ->setParameter('contextShopGroupId', $this->shopContext->getShopGroupId());
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyFilters(QueryBuilder $qb, array $filters): void
    {
        $sqlFilters = (new SqlFilters())
            ->addFilter('id_customer_b2b', 'cb.id_customer_b2b', SqlFilters::MIN_MAX)
            ->addFilter('firstname', 'c.firstname', SqlFilters::WHERE_LIKE)
            ->addFilter('lastname', 'c.lastname', SqlFilters::WHERE_LIKE)
            ->addFilter('email', 'c.email', SqlFilters::WHERE_LIKE)
            ->addFilter('social_title', 'c.id_gender')
            ->addFilter('role', 'link.id_role')
            ->addFilter('company', 'be.name', SqlFilters::WHERE_LIKE)
            ->addFilter('active', 'c.active')
            ->addFilter('status', 'cb.status');

        if (!$this->shopContext->isSingleShopContext()) {
            $sqlFilters->addFilter('id_shop', 's.id_shop');
        }

        $this->filterApplicator->apply($qb, $sqlFilters, $filters);
    }

    private function applySorting(SearchCriteriaInterface $searchCriteria, QueryBuilder $qb): void
    {
        if ('role' !== $searchCriteria->getOrderBy()) {
            $this->searchCriteriaApplicator->applySorting($searchCriteria, $qb);

            return;
        }

        // customers with multiple roles come last
        $qb
            ->orderBy('has_multiple_roles', 'ASC')
            ->addOrderBy('role', $searchCriteria->getOrderWay());
    }

    /**
     * Picks the value of the default business entity, or of the first one when the filters exclude the default one.
     */
    private function getDisplayedLinkValue(string $field): string
    {
        return \sprintf("SUBSTRING_INDEX(GROUP_CONCAT(%s ORDER BY link.is_default DESC, be.id_business_entity SEPARATOR '\\n'), '\\n', 1)", $field);
    }
}

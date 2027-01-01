<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Grid\Query\Filter;

use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Interface for service that applies filters for Doctrine query builder
 */
interface DoctrineFilterApplicatorInterface
{
    public function apply(QueryBuilder $qb, SqlFilters $filters, array $filterValues);
}

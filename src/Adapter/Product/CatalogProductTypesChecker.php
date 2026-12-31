<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Product;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Product\CatalogProductTypesCheckerInterface;

final class CatalogProductTypesChecker implements CatalogProductTypesCheckerInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix
    ) {
    }

    public function hasSeveralProductTypes(): bool
    {
        $firstType = $this->connection->createQueryBuilder()
            ->select('p.product_type')
            ->from($this->dbPrefix . 'product', 'p')
            ->where('p.product_type != :undefinedType')
            ->setParameter('undefinedType', ProductType::TYPE_UNDEFINED)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne()
        ;

        if (false === $firstType) {
            return false;
        }

        // Stops at the first product of another type, so a mixed catalog is not scanned entirely
        $otherType = $this->connection->createQueryBuilder()
            ->select('p.product_type')
            ->from($this->dbPrefix . 'product', 'p')
            ->where('p.product_type != :undefinedType')
            ->andWhere('p.product_type != :firstType')
            ->setParameter('undefinedType', ProductType::TYPE_UNDEFINED)
            ->setParameter('firstType', $firstType)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne()
        ;

        return false !== $otherType;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;

final class CustomerGroupRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
    ) {
    }

    /**
     * @param int[] $shopIds
     *
     * @return array<int, array{id_group: string, name: string}> groups associated to at least one of the shops, sorted by name
     */
    public function getNamesAssociatedToShops(LanguageId $languageId, array $shopIds): array
    {
        $shopAssociationQuery = $this->connection->createQueryBuilder()
            ->select('1')
            ->from($this->dbPrefix . 'group_shop', 'gs')
            ->where('gs.id_group = g.id_group')
            ->andWhere('gs.id_shop IN (:shopIds)')
        ;

        $qb = $this->connection->createQueryBuilder()
            ->select('g.id_group', 'gl.name')
            ->from($this->dbPrefix . 'group', 'g')
            ->innerJoin('g', $this->dbPrefix . 'group_lang', 'gl', 'gl.id_group = g.id_group AND gl.id_lang = :languageId')
            ->where('EXISTS (' . $shopAssociationQuery->getSQL() . ')')
            ->setParameter('languageId', $languageId->getValue())
            ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER)
            ->orderBy('gl.name', 'ASC')
            ->addOrderBy('g.id_group', 'ASC')
        ;

        return $qb->executeQuery()->fetchAllAssociative();
    }
}

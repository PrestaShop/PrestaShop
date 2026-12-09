<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;

class BusinessEntityAddressRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
    ) {
    }

    /**
     * @return BusinessEntityAddressRow[]
     */
    public function getAddresses(int $businessEntityId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select(
                'a.id_address',
                'a.alias',
                'a.id_country',
                'bea.address_type',
                'bea.is_default'
            )
            ->from($this->dbPrefix . 'business_entity_address', 'bea')
            ->innerJoin('bea', $this->dbPrefix . 'address', 'a', 'a.id_address = bea.id_address')
            ->where('bea.id_business_entity = :businessEntityId')
            ->andWhere('a.deleted = 0')
            ->orderBy('bea.is_default', 'DESC')
            ->addOrderBy('bea.id_business_entity_address', 'ASC')
            ->setParameter('businessEntityId', $businessEntityId)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): BusinessEntityAddressRow => new BusinessEntityAddressRow(
                (int) $row['id_address'],
                (string) $row['alias'],
                AddressTypeEnum::from((string) $row['address_type']),
                (bool) $row['is_default'],
                (int) $row['id_country'],
            ),
            $rows
        );
    }

    /**
     * @param array<int>|null $shopIds
     */
    public function findDefaultBillingCountryId(int $businessEntityId, ?array $shopIds = null): ?int
    {
        $qb = $this->createDefaultBillingCountryQueryBuilder()
            ->andWhere('bea.id_business_entity = :businessEntityId')
            ->setParameter('businessEntityId', $businessEntityId);

        if (null !== $shopIds) {
            $qb
                ->innerJoin('bea', $this->dbPrefix . 'business_entity', 'be', 'be.id_business_entity = bea.id_business_entity')
                ->andWhere('be.id_shop IN (:shopIds)')
                ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER);
        }

        $countryId = $qb->executeQuery()->fetchOne();

        return false === $countryId ? null : (int) $countryId;
    }

    public function createDefaultBillingCountryQueryBuilder(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select('a.id_country')
            ->from($this->dbPrefix . 'business_entity_address', 'bea')
            ->innerJoin('bea', $this->dbPrefix . 'address', 'a', 'a.id_address = bea.id_address')
            ->where('bea.address_type IN (:addressTypes)')
            ->andWhere('a.deleted = 0')
            ->orderBy('bea.is_default', 'DESC')
            ->addOrderBy('bea.id_business_entity_address', 'ASC')
            ->setParameter(
                'addressTypes',
                array_map(static fn (AddressTypeEnum $addressType): string => $addressType->value, AddressTypeEnum::billingTypes()),
                ArrayParameterType::STRING
            )
            ->setMaxResults(1);
    }
}

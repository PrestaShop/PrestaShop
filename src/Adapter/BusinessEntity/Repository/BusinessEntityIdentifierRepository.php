<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;

class BusinessEntityIdentifierRepository
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
        private readonly BusinessEntityAddressRepository $businessEntityAddressRepository,
    ) {
    }

    /**
     * @param array<BusinessEntityIdentifierData> $identifiers
     * @param array<int>|null $shopIds
     *
     * @return array<DuplicateBusinessIdentifier>
     */
    public function findUsedInDefaultBillingCountry(
        array $identifiers,
        int $countryId,
        ?int $excludedBusinessEntityId = null,
        ?array $shopIds = null,
    ): array {
        if (!count($identifiers)) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();

        $defaultBillingCountry = $this->businessEntityAddressRepository
            ->createDefaultBillingCountryQueryBuilder()
            ->andWhere('bea.id_business_entity = be.id_business_entity');
        foreach ($defaultBillingCountry->getParameters() as $name => $value) {
            $qb->setParameter($name, $value, $defaultBillingCountry->getParameterType($name));
        }

        $submittedPairs = [];
        foreach ($identifiers as $identifier) {
            $submittedPairs[] = $qb->expr()->and(
                $qb->expr()->eq('bei.id_business_identifier', $qb->createNamedParameter($identifier->getBusinessIdentifierId(), ParameterType::INTEGER)),
                $qb->expr()->eq('bei.value', $qb->createNamedParameter($identifier->getValue()))
            );
        }

        $qb
            ->select('bi.label', 'bei.value', 'be.name')
            ->from($this->dbPrefix . 'business_entity_identifier', 'bei')
            ->innerJoin('bei', $this->dbPrefix . 'business_identifier', 'bi', 'bi.id_business_identifier = bei.id_business_identifier')
            ->innerJoin('bei', $this->dbPrefix . 'business_entity', 'be', 'be.id_business_entity = bei.id_business_entity')
            ->where('be.deleted = 0')
            ->andWhere($qb->expr()->or(...$submittedPairs))
            ->andWhere('(' . $defaultBillingCountry->getSQL() . ') = :countryId')
            ->setParameter('countryId', $countryId)
            ->orderBy('be.id_business_entity', 'ASC')
            ->addOrderBy('bei.id_business_identifier', 'ASC');

        if (null !== $excludedBusinessEntityId) {
            $alreadyCarried = $this->connection->createQueryBuilder()
                ->select('1')
                ->from($this->dbPrefix . 'business_entity_identifier', 'carried')
                ->where('carried.id_business_entity = :excludedBusinessEntityId')
                ->andWhere('carried.id_business_identifier = bei.id_business_identifier')
                ->andWhere('carried.value = bei.value');

            if (null !== $shopIds) {
                $alreadyCarried
                    ->innerJoin('carried', $this->dbPrefix . 'business_entity', 'carried_be', 'carried_be.id_business_entity = carried.id_business_entity')
                    ->andWhere('carried_be.id_shop IN (:shopIds)');
            }

            $qb
                ->andWhere('NOT EXISTS (' . $alreadyCarried->getSQL() . ')')
                ->setParameter('excludedBusinessEntityId', $excludedBusinessEntityId);
        }

        if (null !== $shopIds) {
            $qb
                ->andWhere('be.id_shop IN (:shopIds)')
                ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER);
        }

        return array_map(
            static fn (array $row): DuplicateBusinessIdentifier => new DuplicateBusinessIdentifier(
                (string) $row['label'],
                (string) $row['value'],
                (string) $row['name'],
            ),
            $qb->executeQuery()->fetchAllAssociative()
        );
    }
}

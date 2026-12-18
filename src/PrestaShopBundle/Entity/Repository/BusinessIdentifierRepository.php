<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Entity\Repository;

use Doctrine\ORM\EntityRepository;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;

/**
 * @extends EntityRepository<BusinessIdentifier>
 */
class BusinessIdentifierRepository extends EntityRepository
{
    /**
     * @return array<BusinessIdentifier>
     */
    public function findAllNotDeleted(): array
    {
        return $this->findBy(['deleted' => false], ['label' => 'ASC']);
    }

    /**
     * @param array<int> $businessIdentifierIds
     *
     * @return array<int, BusinessIdentifier>
     */
    public function findByIdsIndexedById(array $businessIdentifierIds): array
    {
        if (!count($businessIdentifierIds)) {
            return [];
        }

        /** @var array<BusinessIdentifier> $businessIdentifiers */
        $businessIdentifiers = $this->createQueryBuilder('bi')
            ->where('bi.id IN (:businessIdentifierIds)')
            ->andWhere('bi.deleted = false')
            ->setParameter('businessIdentifierIds', array_unique($businessIdentifierIds))
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($businessIdentifiers as $businessIdentifier) {
            $indexed[$businessIdentifier->getId()] = $businessIdentifier;
        }

        return $indexed;
    }
}

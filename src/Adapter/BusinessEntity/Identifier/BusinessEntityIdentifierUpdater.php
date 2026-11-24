<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;

final class BusinessEntityIdentifierUpdater
{
    public function __construct(
        private readonly BusinessIdentifierRepository $businessIdentifierRepository,
    ) {
    }

    /**
     * @throws BusinessIdentifierNotFoundException
     */
    public function update(BusinessEntity $businessEntity, BusinessEntityIdentifierCollection $identifiers): void
    {
        $identifierData = $identifiers->toArray();
        $detachable = $this->indexAttachedByBusinessIdentifierId($businessEntity);
        $businessIdentifiers = $this->resolveNewBusinessIdentifiers($identifierData, array_keys($detachable));

        foreach ($identifierData as $identifier) {
            $businessIdentifierId = $identifier->getBusinessIdentifierId();

            if (isset($detachable[$businessIdentifierId])) {
                $detachable[$businessIdentifierId]->setValue($identifier->getValue());
                unset($detachable[$businessIdentifierId]);

                continue;
            }

            $businessEntityIdentifier = new BusinessEntityIdentifier();
            $businessEntityIdentifier->setBusinessIdentifier($businessIdentifiers[$businessIdentifierId]);
            $businessEntityIdentifier->setValue($identifier->getValue());

            $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);
        }

        foreach ($detachable as $businessEntityIdentifier) {
            $businessEntity->removeBusinessEntityIdentifier($businessEntityIdentifier);
        }
    }

    /**
     * @return array<int, string>
     */
    public function extractSubmittedValues(BusinessEntityIdentifierCollection $identifiers): array
    {
        $values = [];
        foreach ($identifiers->toArray() as $identifier) {
            $values[$identifier->getBusinessIdentifierId()] = $identifier->getValue();
        }
        ksort($values);

        return $values;
    }

    /**
     * @param array<BusinessEntityIdentifierData> $identifiers
     * @param array<int> $attachedBusinessIdentifierIds
     *
     * @return array<int, BusinessIdentifier>
     *
     * @throws BusinessIdentifierNotFoundException
     */
    private function resolveNewBusinessIdentifiers(array $identifiers, array $attachedBusinessIdentifierIds): array
    {
        $submittedBusinessIdentifierIds = array_map(
            static fn (BusinessEntityIdentifierData $identifier): int => $identifier->getBusinessIdentifierId(),
            $identifiers
        );
        $businessIdentifierIds = array_diff($submittedBusinessIdentifierIds, $attachedBusinessIdentifierIds);

        $businessIdentifiers = $this->businessIdentifierRepository->findByIdsIndexedById($businessIdentifierIds);

        foreach ($businessIdentifierIds as $businessIdentifierId) {
            if (!isset($businessIdentifiers[$businessIdentifierId])) {
                throw new BusinessIdentifierNotFoundException(
                    sprintf('Business identifier with id %d was not found.', $businessIdentifierId)
                );
            }
        }

        return $businessIdentifiers;
    }

    /**
     * @return array<int, BusinessEntityIdentifier>
     */
    private function indexAttachedByBusinessIdentifierId(BusinessEntity $businessEntity): array
    {
        $attached = [];
        foreach ($businessEntity->getBusinessEntityIdentifiers() as $businessEntityIdentifier) {
            $attached[$businessEntityIdentifier->getBusinessIdentifier()->getId()] = $businessEntityIdentifier;
        }

        return $attached;
    }
}

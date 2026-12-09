<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;

final class BusinessEntityIdentifierCollection
{
    /**
     * @var array<BusinessEntityIdentifierData>
     */
    private readonly array $identifiers;

    /**
     * @param array<array{businessIdentifierId: int, value: string}> $identifiers
     *
     * @throws BusinessEntityIdentifierConstraintException
     */
    public function __construct(array $identifiers)
    {
        $identifierData = array_map(
            static fn (array $identifier): BusinessEntityIdentifierData => new BusinessEntityIdentifierData(
                $identifier['businessIdentifierId'],
                $identifier['value']
            ),
            array_values($identifiers)
        );

        $this->assertAtLeastOneIdentifier($identifierData);
        $this->assertIdentifierTypesAreUnique($identifierData);

        $this->identifiers = $identifierData;
    }

    /**
     * @return array<BusinessEntityIdentifierData>
     */
    public function toArray(): array
    {
        return $this->identifiers;
    }

    /**
     * @param array<BusinessEntityIdentifierData> $identifiers
     *
     * @throws BusinessEntityIdentifierConstraintException
     */
    private function assertAtLeastOneIdentifier(array $identifiers): void
    {
        if (!count($identifiers)) {
            throw new BusinessEntityIdentifierConstraintException(
                'A business entity must carry at least one business identifier.',
                BusinessEntityIdentifierConstraintException::MISSING_IDENTIFIER
            );
        }
    }

    /**
     * @param array<BusinessEntityIdentifierData> $identifiers
     *
     * @throws BusinessEntityIdentifierConstraintException
     */
    private function assertIdentifierTypesAreUnique(array $identifiers): void
    {
        $businessIdentifierIds = array_map(
            static fn (BusinessEntityIdentifierData $identifier): int => $identifier->getBusinessIdentifierId(),
            $identifiers
        );

        if (count($businessIdentifierIds) === count(array_unique($businessIdentifierIds))) {
            return;
        }

        throw new BusinessEntityIdentifierConstraintException(
            'A business entity cannot carry the same business identifier twice.',
            BusinessEntityIdentifierConstraintException::DUPLICATE_IDENTIFIER_TYPE
        );
    }
}

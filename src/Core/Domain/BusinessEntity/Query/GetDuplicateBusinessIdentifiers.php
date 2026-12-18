<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\CountryId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class GetDuplicateBusinessIdentifiers
{
    /**
     * @var array<BusinessEntityIdentifierData>
     */
    private readonly array $identifiers;

    private readonly ?CountryId $countryId;

    private readonly ?BusinessEntityId $excludedBusinessEntityId;

    /**
     * @param array<array{businessIdentifierId: int, value: string}> $identifiers
     *
     * @throws BusinessEntityIdentifierConstraintException
     */
    public function __construct(
        array $identifiers,
        private readonly ShopConstraint $shopConstraint,
        ?int $countryId = null,
        ?int $excludedBusinessEntityId = null,
    ) {
        $this->identifiers = array_map(
            static fn (array $identifier): BusinessEntityIdentifierData => new BusinessEntityIdentifierData(
                $identifier['businessIdentifierId'],
                $identifier['value']
            ),
            array_values($identifiers)
        );
        $this->countryId = null === $countryId ? null : new CountryId($countryId);
        $this->excludedBusinessEntityId = null === $excludedBusinessEntityId
            ? null
            : new BusinessEntityId($excludedBusinessEntityId);
    }

    /**
     * @return array<BusinessEntityIdentifierData>
     */
    public function getIdentifiers(): array
    {
        return $this->identifiers;
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }

    public function getCountryId(): ?CountryId
    {
        return $this->countryId;
    }

    public function getExcludedBusinessEntityId(): ?BusinessEntityId
    {
        return $this->excludedBusinessEntityId;
    }
}

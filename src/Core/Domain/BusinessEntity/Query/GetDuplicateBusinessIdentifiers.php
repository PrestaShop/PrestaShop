<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\CountryId;

final class GetDuplicateBusinessIdentifiers
{
    private readonly ?CountryId $countryId;

    private readonly ?BusinessEntityId $excludedBusinessEntityId;

    /**
     * @param array<BusinessEntityIdentifierData> $identifiers
     */
    public function __construct(
        private readonly array $identifiers,
        ?int $countryId = null,
        ?int $excludedBusinessEntityId = null,
    ) {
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

    public function getCountryId(): ?CountryId
    {
        return $this->countryId;
    }

    public function getExcludedBusinessEntityId(): ?BusinessEntityId
    {
        return $this->excludedBusinessEntityId;
    }
}

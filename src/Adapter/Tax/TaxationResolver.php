<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Tax;

use Address;
use Group;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Tax\Taxation;

/**
 * Single place deciding how a sale is taxed: whether taxes apply at all, which address
 * they are based on, which country is used when there is no address, and whether a
 * VAT number exempts the buyer.
 */
final class TaxationResolver
{
    public const FORCE_TAX_IN_SHOP_COUNTRY = 'PS_TAX_FORCE_SHOP_COUNTRY';

    private const INVOICE_ADDRESS = 'id_address_invoice';

    public function __construct(private readonly Configuration $configuration)
    {
    }

    public function isTaxEnabled(?int $shopId = null): bool
    {
        return (bool) $this->getConfiguration('PS_TAX', $shopId);
    }

    public function resolve(int $deliveryAddressId, int $invoiceAddressId, ?int $shopId = null): Taxation
    {
        return $this->resolveForAddress($this->getAddressId($deliveryAddressId, $invoiceAddressId, $shopId), $shopId);
    }

    public function resolveForAddress(int $addressId, ?int $shopId = null): Taxation
    {
        $location = $this->getAddressLocation($addressId);
        if ($location === null) {
            return new Taxation($addressId, 0, 0, '', false);
        }

        $countryId = (int) $location['id_country'];

        return new Taxation(
            $addressId,
            $countryId,
            (int) $location['id_state'],
            (string) $location['postcode'],
            $this->isVatExempt($countryId, $location['vat_number'], $shopId)
        );
    }

    /**
     * A visitor without address is taxed in the country of the context when it differs from
     * the shop one, else at the shop address, else in the default country.
     */
    public function resolveWithoutAddress(int $contextCountryId, ?int $shopId = null): Taxation
    {
        $shopCountryId = (int) $this->getConfiguration('PS_SHOP_COUNTRY_ID', $shopId);
        if ($contextCountryId > 0 && $contextCountryId !== $shopCountryId) {
            return new Taxation(0, $contextCountryId, 0, '0', false);
        }

        if ($shopCountryId > 0) {
            return new Taxation(
                0,
                $shopCountryId,
                (int) $this->getConfiguration('PS_SHOP_STATE_ID', $shopId),
                (string) $this->getConfiguration('PS_SHOP_CODE', $shopId),
                false
            );
        }

        return new Taxation(0, (int) $this->getConfiguration('PS_COUNTRY_DEFAULT', $shopId), 0, '0', false);
    }

    public function getAddressId(int $deliveryAddressId, int $invoiceAddressId, ?int $shopId = null): int
    {
        return $this->isBasedOnDeliveryAddress($deliveryAddressId, $shopId) ? $deliveryAddressId : $invoiceAddressId;
    }

    public function isBasedOnDeliveryAddress(int $deliveryAddressId, ?int $shopId = null): bool
    {
        if ($this->getConfiguration('PS_TAX_ADDRESS_TYPE', $shopId) !== self::INVOICE_ADDRESS) {
            return true;
        }

        if (!$this->isForceEnabled($shopId)) {
            return false;
        }

        $delivery = $this->getAddressLocation($deliveryAddressId);

        return $delivery !== null && $this->isTaxForcedInCountry((int) $delivery['id_country'], $shopId);
    }

    /**
     * Country of the address, or the default country when the address is unknown.
     */
    public function getCountryId(int $addressId, ?int $shopId = null): int
    {
        $location = $this->getAddressLocation($addressId);

        return (int) ($location['id_country'] ?? $this->getConfiguration('PS_COUNTRY_DEFAULT', $shopId));
    }

    /**
     * Goods delivered in the shop country are taxed there, whoever is invoiced.
     */
    public function isTaxForcedInCountry(int $countryId, ?int $shopId = null): bool
    {
        return $countryId > 0
            && $this->isForceEnabled($shopId)
            && $countryId === (int) $this->getConfiguration('PS_SHOP_COUNTRY_ID', $shopId);
    }

    public function isVatExempt(int $countryId, ?string $vatNumber, ?int $shopId = null): bool
    {
        return !empty($vatNumber)
            && $this->getConfiguration('VATNUMBER_MANAGEMENT', $shopId)
            && $countryId !== (int) $this->getConfiguration('VATNUMBER_COUNTRY', $shopId)
            && !$this->isTaxForcedInCountry($countryId, $shopId);
    }

    /**
     * Prices are displayed tax excluded when the customer group says so, or when the buyer is VAT exempt.
     *
     * @return int PS_TAX_EXC or PS_TAX_INC
     */
    public function getPriceDisplayMethod(int $groupId, int $taxAddressId = 0, ?int $shopId = null): int
    {
        $method = (int) Group::getPriceDisplayMethod($groupId);
        if ($method !== PS_TAX_EXC && $this->resolveForAddress($taxAddressId, $shopId)->vatExempt) {
            return PS_TAX_EXC;
        }

        return $method;
    }

    /**
     * The legacy lookup is kept: the front office has no DBAL connection, and it shares its
     * per-request cache with the legacy classes.
     *
     * @return array{id_country: int|string, id_state: int|string, vat_number: string|null, postcode: string|null}|null
     */
    private function getAddressLocation(int $addressId): ?array
    {
        if ($addressId <= 0) {
            return null;
        }

        return Address::getCountryAndState($addressId) ?: null;
    }

    private function isForceEnabled(?int $shopId): bool
    {
        return (bool) $this->getConfiguration(self::FORCE_TAX_IN_SHOP_COUNTRY, $shopId);
    }

    private function getConfiguration(string $key, ?int $shopId): mixed
    {
        return $this->configuration->get($key, null, $shopId ? ShopConstraint::shop($shopId) : null);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command;

use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\SetBusinessEntityAddressesHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\AbstractBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityAddressCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\State\Exception\StateConstraintException;

/**
 * @see SetBusinessEntityAddressesHandlerInterface
 *
 * @phpstan-import-type NewAddressData from AbstractBusinessEntityAddress
 *
 * @phpstan-type SubmittedAddressData NewAddressData|array{addressId: int, default: bool}
 */
final class SetBusinessEntityAddressesCommand
{
    private readonly BusinessEntityId $businessEntityId;

    /**
     * @var BusinessEntityAddressCollection<BusinessEntityBillingAddress|ExistingBusinessEntityAddress, BusinessEntityShippingAddress|ExistingBusinessEntityAddress>
     */
    private readonly BusinessEntityAddressCollection $addresses;

    /**
     * @param array<SubmittedAddressData> $billingAddresses
     * @param array<SubmittedAddressData> $shippingAddresses
     *
     * @throws AddressConstraintException
     * @throws BusinessEntityBillingAddressConstraintException
     * @throws BusinessEntityConstraintException
     * @throws CountryConstraintException
     * @throws StateConstraintException
     */
    public function __construct(
        int $businessEntityId,
        bool $billingAddressAsShippingAddress,
        array $billingAddresses,
        array $shippingAddresses,
        private readonly ShopConstraint $shopConstraint,
    ) {
        $this->businessEntityId = new BusinessEntityId($businessEntityId);
        $this->addresses = new BusinessEntityAddressCollection(
            $billingAddressAsShippingAddress,
            $this->buildAddresses($billingAddresses, BusinessEntityBillingAddress::class),
            $this->buildAddresses($shippingAddresses, BusinessEntityShippingAddress::class),
        );
    }

    public function getBusinessEntityId(): BusinessEntityId
    {
        return $this->businessEntityId;
    }

    /**
     * @return BusinessEntityAddressCollection<BusinessEntityBillingAddress|ExistingBusinessEntityAddress, BusinessEntityShippingAddress|ExistingBusinessEntityAddress>
     */
    public function getAddresses(): BusinessEntityAddressCollection
    {
        return $this->addresses;
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }

    /**
     * @template TNewAddress of AbstractBusinessEntityAddress
     *
     * @param array<SubmittedAddressData> $addresses
     * @param class-string<TNewAddress> $newAddressClass
     *
     * @return list<TNewAddress|ExistingBusinessEntityAddress>
     *
     * @throws AddressConstraintException
     * @throws CountryConstraintException
     * @throws StateConstraintException
     */
    private function buildAddresses(array $addresses, string $newAddressClass): array
    {
        $builtAddresses = [];
        foreach ($addresses as $address) {
            $builtAddresses[] = isset($address['addressId'])
                ? new ExistingBusinessEntityAddress($address['addressId'], $address['default'])
                : $newAddressClass::fromArray($address);
        }

        return $builtAddresses;
    }
}

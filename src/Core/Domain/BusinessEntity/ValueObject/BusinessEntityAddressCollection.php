<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;

/**
 * @template-covariant TBillingAddress of AbstractBusinessEntityAddress|ExistingBusinessEntityAddress
 * @template-covariant TShippingAddress of AbstractBusinessEntityAddress|ExistingBusinessEntityAddress
 */
final class BusinessEntityAddressCollection
{
    /**
     * @param array<TBillingAddress> $billingAddresses
     * @param array<TShippingAddress> $shippingAddresses
     *
     * @throws BusinessEntityBillingAddressConstraintException
     */
    public function __construct(
        private readonly bool $billingAddressAsShippingAddress,
        private readonly array $billingAddresses,
        private readonly array $shippingAddresses,
    ) {
        $this->assertBillingAddressExistsWhenUsedAsShipping();
        $this->assertSingleDefaultAddress(
            $this->billingAddresses,
            BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_BILLING_ADDRESS,
            BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_BILLING_ADDRESSES
        );

        if (!$this->billingAddressAsShippingAddress) {
            $this->assertSingleDefaultAddress(
                $this->shippingAddresses,
                BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_SHIPPING_ADDRESS,
                BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_SHIPPING_ADDRESSES
            );
        }
    }

    public function isBillingAddressAsShippingAddress(): bool
    {
        return $this->billingAddressAsShippingAddress;
    }

    /**
     * @return array<TBillingAddress>
     */
    public function getBillingAddresses(): array
    {
        return $this->billingAddresses;
    }

    /**
     * @return array<TShippingAddress>
     */
    public function getShippingAddresses(): array
    {
        return $this->shippingAddresses;
    }

    /**
     * @throws BusinessEntityBillingAddressConstraintException
     */
    private function assertBillingAddressExistsWhenUsedAsShipping(): void
    {
        if ($this->billingAddressAsShippingAddress && [] === $this->billingAddresses) {
            throw new BusinessEntityBillingAddressConstraintException(
                code: BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS_USED_AS_SHIPPING
            );
        }
    }

    /**
     * @param array<AbstractBusinessEntityAddress|ExistingBusinessEntityAddress> $addresses
     *
     * @throws BusinessEntityBillingAddressConstraintException
     */
    private function assertSingleDefaultAddress(array $addresses, int $missingDefaultCode, int $multipleDefaultsCode): void
    {
        if ([] === $addresses) {
            return;
        }

        $defaultAddressCount = 0;
        foreach ($addresses as $address) {
            if ($address->isDefault()) {
                ++$defaultAddressCount;
            }
        }

        if (0 === $defaultAddressCount) {
            throw new BusinessEntityBillingAddressConstraintException(code: $missingDefaultCode);
        }

        if ($defaultAddressCount > 1) {
            throw new BusinessEntityBillingAddressConstraintException(code: $multipleDefaultsCode);
        }
    }
}

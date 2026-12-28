<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\ValueObject;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityAddressCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;

class BusinessEntityAddressCollectionTest extends TestCase
{
    public function testItKeepsTheSubmittedAddresses(): void
    {
        $billingAddresses = [new ExistingBusinessEntityAddress(11, true), $this->newBillingAddress(false)];
        $shippingAddresses = [new ExistingBusinessEntityAddress(12, false), $this->newShippingAddress(true)];

        $collection = new BusinessEntityAddressCollection(false, $billingAddresses, $shippingAddresses);

        $this->assertFalse($collection->isBillingAddressAsShippingAddress());
        $this->assertSame($billingAddresses, $collection->getBillingAddresses());
        $this->assertSame($shippingAddresses, $collection->getShippingAddresses());
    }

    public function testItAcceptsNoAddressAtAllWhenTheBillingAddressIsNotUsedAsShipping(): void
    {
        $collection = new BusinessEntityAddressCollection(false, [], []);

        $this->assertSame([], $collection->getBillingAddresses());
        $this->assertSame([], $collection->getShippingAddresses());
    }

    public function testItDoesNotCheckTheShippingDefaultsWhenTheBillingAddressIsUsedAsShipping(): void
    {
        $shippingAddresses = [new ExistingBusinessEntityAddress(12, true), new ExistingBusinessEntityAddress(13, true)];

        $collection = new BusinessEntityAddressCollection(true, [new ExistingBusinessEntityAddress(11, true)], $shippingAddresses);

        $this->assertSame($shippingAddresses, $collection->getShippingAddresses());
    }

    public function testItRejectsAMissingBillingAddressWhenItIsUsedAsShipping(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS_USED_AS_SHIPPING);

        new BusinessEntityAddressCollection(true, [], [new ExistingBusinessEntityAddress(12, true)]);
    }

    public function testItRejectsBillingAddressesWithoutDefault(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_BILLING_ADDRESS);

        new BusinessEntityAddressCollection(false, [new ExistingBusinessEntityAddress(11, false), $this->newBillingAddress(false)], []);
    }

    public function testItRejectsTwoDefaultBillingAddresses(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_BILLING_ADDRESSES);

        new BusinessEntityAddressCollection(false, [new ExistingBusinessEntityAddress(11, true), $this->newBillingAddress(true)], []);
    }

    public function testItRejectsShippingAddressesWithoutDefault(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_SHIPPING_ADDRESS);

        new BusinessEntityAddressCollection(false, [], [new ExistingBusinessEntityAddress(12, false), $this->newShippingAddress(false)]);
    }

    public function testItRejectsTwoDefaultShippingAddresses(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_SHIPPING_ADDRESSES);

        new BusinessEntityAddressCollection(false, [], [new ExistingBusinessEntityAddress(12, true), $this->newShippingAddress(true)]);
    }

    public function testAnExistingAddressRejectsANonPositiveId(): void
    {
        $this->expectException(AddressConstraintException::class);
        $this->expectExceptionCode(AddressConstraintException::INVALID_ID);

        new ExistingBusinessEntityAddress(0, true);
    }

    private function newBillingAddress(bool $default): BusinessEntityBillingAddress
    {
        return new BusinessEntityBillingAddress('Billing', 'a', null, 'City', '00000', 8, $default, null);
    }

    private function newShippingAddress(bool $default): BusinessEntityShippingAddress
    {
        return new BusinessEntityShippingAddress('Shipping', 'a', null, 'City', '00000', 8, $default, null);
    }
}

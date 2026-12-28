<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

class SetBusinessEntityAddressesCommandTest extends TestCase
{
    public function testItExposesTheSubmittedAddresses(): void
    {
        $shopConstraint = ShopConstraint::shop(2);

        $command = new SetBusinessEntityAddressesCommand(
            7,
            false,
            [
                ['addressId' => 11, 'default' => false],
                ['alias' => 'Billing', 'address1' => 'a', 'city' => 'City', 'postcode' => '00000', 'countryId' => 8, 'default' => true],
            ],
            [['alias' => 'Shipping', 'address1' => 'a', 'city' => 'City', 'postcode' => '00000', 'countryId' => 8, 'default' => true]],
            $shopConstraint
        );
        $addresses = $command->getAddresses();

        $this->assertSame(7, $command->getBusinessEntityId()->getValue());
        $this->assertSame($shopConstraint, $command->getShopConstraint());
        $this->assertFalse($addresses->isBillingAddressAsShippingAddress());
        $this->assertEquals(
            [
                new ExistingBusinessEntityAddress(11, false),
                new BusinessEntityBillingAddress('Billing', 'a', null, 'City', '00000', 8, true, null),
            ],
            $addresses->getBillingAddresses()
        );
        $this->assertEquals(
            [new BusinessEntityShippingAddress('Shipping', 'a', null, 'City', '00000', 8, true, null)],
            $addresses->getShippingAddresses()
        );
    }

    public function testItRejectsInconsistentAddresses(): void
    {
        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS_USED_AS_SHIPPING);

        new SetBusinessEntityAddressesCommand(7, true, [], [], ShopConstraint::shop(1));
    }

    public function testItRejectsAnInvalidBusinessEntityId(): void
    {
        $this->expectException(BusinessEntityConstraintException::class);
        $this->expectExceptionCode(BusinessEntityConstraintException::INVALID_ID);

        new SetBusinessEntityAddressesCommand(0, true, [['addressId' => 11, 'default' => true]], [], ShopConstraint::shop(1));
    }
}

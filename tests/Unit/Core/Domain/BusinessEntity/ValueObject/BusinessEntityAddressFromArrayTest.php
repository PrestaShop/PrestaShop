<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\ValueObject;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\State\ValueObject\NoStateId;

class BusinessEntityAddressFromArrayTest extends TestCase
{
    public function testItBuildsAnAddressFromEveryField(): void
    {
        $address = BusinessEntityShippingAddress::fromArray([
            'alias' => 'Warehouse',
            'address1' => '1 Dock St',
            'address2' => 'Gate B',
            'city' => 'Austin',
            'postcode' => '73301',
            'countryId' => 21,
            'default' => true,
            'stateId' => 44,
            'phone' => '0102030405',
            'phoneMobile' => '0607080910',
            'dni' => '12345678A',
        ]);

        $this->assertEquals(
            new BusinessEntityShippingAddress('Warehouse', '1 Dock St', 'Gate B', 'Austin', '73301', 21, true, 44, '0102030405', '0607080910', '12345678A'),
            $address
        );
    }

    public function testItLeavesTheOptionalFieldsEmptyWhenTheyAreNotGiven(): void
    {
        $address = BusinessEntityBillingAddress::fromArray([
            'alias' => 'Head office',
            'address1' => '1 Head St',
            'city' => 'Paris',
            'postcode' => '75001',
            'countryId' => 8,
            'default' => false,
        ]);

        $this->assertNull($address->getAddress2());
        $this->assertInstanceOf(NoStateId::class, $address->getStateId());
        $this->assertNull($address->getPhone());
        $this->assertNull($address->getPhoneMobile());
        $this->assertNull($address->getDni());
        $this->assertFalse($address->isDefault());
    }
}

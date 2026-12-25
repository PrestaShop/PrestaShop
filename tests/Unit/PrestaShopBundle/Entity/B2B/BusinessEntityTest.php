<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Entity\B2B;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityAddress;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;

class BusinessEntityTest extends TestCase
{
    public function testIdentifierValuesAreIndexedAndOrderedByType(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, 7, '12345678900099');
        $this->attach($businessEntity, 4, 'FR12345678901');

        $this->assertSame([4 => 'FR12345678901', 7 => '12345678900099'], $businessEntity->getIdentifierValues());
    }

    public function testAnIdentifierWhoseTypeWasDeletedIsKept(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, 4, 'FR12345678901');
        $this->attach($businessEntity, 9, 'RETIRED-1', true);

        $this->assertSame([4 => 'FR12345678901', 9 => 'RETIRED-1'], $businessEntity->getIdentifierValues());
    }

    public function testAddressValuesAreOrderedByAddressAndType(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attachAddress($businessEntity, 9, AddressTypeEnum::INVOICE);
        $this->attachAddress($businessEntity, 4, AddressTypeEnum::INVOICE);
        $this->attachAddress($businessEntity, 4, AddressTypeEnum::DELIVERY);

        $this->assertSame([
            ['id_address' => 4, 'address_type' => 'delivery', 'is_default' => false],
            ['id_address' => 4, 'address_type' => 'invoice', 'is_default' => false],
            ['id_address' => 9, 'address_type' => 'invoice', 'is_default' => false],
        ], $businessEntity->getAddressValues());
    }

    private function attachAddress(BusinessEntity $businessEntity, int $addressId, AddressTypeEnum $addressType): void
    {
        $businessEntity->addBusinessEntityAddress((new BusinessEntityAddress())
            ->setAddressId($addressId)
            ->setAddressType($addressType)
            ->setIsDefault(false));
    }

    private function attach(BusinessEntity $businessEntity, int $businessIdentifierId, string $value, bool $deleted = false): void
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($businessIdentifierId);
        $businessIdentifier->method('isDeleted')->willReturn($deleted);

        $businessEntityIdentifier = new BusinessEntityIdentifier();
        $businessEntityIdentifier->setBusinessIdentifier($businessIdentifier);
        $businessEntityIdentifier->setValue($value);

        $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);
    }
}

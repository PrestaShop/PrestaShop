<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\Address;

use Address;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Address\Repository\AddressRepository;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Address\BusinessEntityAddressUpdater;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityAddressCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityAddress;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use TypeError;

class BusinessEntityAddressUpdaterTest extends TestCase
{
    public function testItLinksNewAddressesAsBothWhenTheBillingAddressIsUsedForShipping(): void
    {
        $businessEntity = new BusinessEntity();
        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->exactly(2))
            ->method('add')
            ->willReturnOnConsecutiveCalls(new AddressId(101), new AddressId(102));

        $createdAddressIds = $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
            true,
            [new BusinessEntityBillingAddress('Head office', 'a', null, 'City', '00000', 8, true, null), $this->newBillingAddress(false)],
            [],
        ));

        $this->assertEquals([new AddressId(101), new AddressId(102)], $createdAddressIds);
        $this->assertSame([
            ['id_address' => 101, 'address_type' => 'both', 'is_default' => true],
            ['id_address' => 102, 'address_type' => 'invoice', 'is_default' => false],
        ], $businessEntity->getAddressValues());
    }

    public function testItLinksNewAddressesWithTheirOwnTypeWhenShippingIsSeparate(): void
    {
        $businessEntity = new BusinessEntity();
        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willReturnOnConsecutiveCalls(new AddressId(101), new AddressId(102));

        $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
            false,
            [$this->newBillingAddress(true)],
            [$this->newShippingAddress(true)],
        ));

        $this->assertSame([
            ['id_address' => 101, 'address_type' => 'invoice', 'is_default' => true],
            ['id_address' => 102, 'address_type' => 'delivery', 'is_default' => true],
        ], $businessEntity->getAddressValues());
    }

    public function testItNeverMakesAShippingAddressDefaultWhenTheBillingAddressIsUsedForShipping(): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 6, AddressTypeEnum::DELIVERY, true);

        $this->buildUpdater()->update($businessEntity, new BusinessEntityAddressCollection(
            true,
            [new ExistingBusinessEntityAddress(5, true)],
            [new ExistingBusinessEntityAddress(6, true)],
        ));

        $this->assertSame([
            ['id_address' => 5, 'address_type' => 'both', 'is_default' => true],
            ['id_address' => 6, 'address_type' => 'delivery', 'is_default' => false],
        ], $businessEntity->getAddressValues());
    }

    public function testItRetypesKeptAddressesWithoutCreatingAny(): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::BOTH, true);
        $this->link($businessEntity, 6, AddressTypeEnum::INVOICE, false);
        $this->link($businessEntity, 7, AddressTypeEnum::DELIVERY, false);

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->never())->method('add');

        $createdAddressIds = $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
            false,
            [new ExistingBusinessEntityAddress(5, false), new ExistingBusinessEntityAddress(6, true)],
            [new ExistingBusinessEntityAddress(7, true)],
        ));

        $this->assertSame([], $createdAddressIds);
        $this->assertSame([
            ['id_address' => 5, 'address_type' => 'invoice', 'is_default' => false],
            ['id_address' => 6, 'address_type' => 'invoice', 'is_default' => true],
            ['id_address' => 7, 'address_type' => 'delivery', 'is_default' => true],
        ], $businessEntity->getAddressValues());
    }

    /**
     * @dataProvider provideSwitchStates
     */
    public function testANonDefaultBothAddressKeepsItsType(bool $billingAddressAsShippingAddress): void
    {
        $defaultBillingType = $billingAddressAsShippingAddress ? AddressTypeEnum::BOTH : AddressTypeEnum::INVOICE;
        $shippingAddresses = $billingAddressAsShippingAddress ? [] : [new ExistingBusinessEntityAddress(8, true)];

        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, $defaultBillingType, true);
        $this->link($businessEntity, 7, AddressTypeEnum::BOTH, false);
        if (!$billingAddressAsShippingAddress) {
            $this->link($businessEntity, 8, AddressTypeEnum::DELIVERY, true);
        }

        $this->buildUpdater()->update($businessEntity, new BusinessEntityAddressCollection(
            $billingAddressAsShippingAddress,
            [new ExistingBusinessEntityAddress(5, true), new ExistingBusinessEntityAddress(7, false)],
            $shippingAddresses,
        ));

        $this->assertSame(
            ['id_address' => 7, 'address_type' => 'both', 'is_default' => false],
            $businessEntity->getAddressValues()[1]
        );
    }

    public function testANonDefaultBothAddressBecomesABillingOneWhenMadeDefaultWithSeparateShipping(): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 7, AddressTypeEnum::BOTH, false);
        $this->link($businessEntity, 8, AddressTypeEnum::DELIVERY, true);

        $this->buildUpdater()->update($businessEntity, new BusinessEntityAddressCollection(
            false,
            [new ExistingBusinessEntityAddress(5, false), new ExistingBusinessEntityAddress(7, true)],
            [new ExistingBusinessEntityAddress(8, true)],
        ));

        $this->assertSame([
            ['id_address' => 5, 'address_type' => 'invoice', 'is_default' => false],
            ['id_address' => 7, 'address_type' => 'invoice', 'is_default' => true],
            ['id_address' => 8, 'address_type' => 'delivery', 'is_default' => true],
        ], $businessEntity->getAddressValues());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideSwitchStates(): iterable
    {
        yield 'billing address used for shipping' => [true];
        yield 'separate shipping address' => [false];
    }

    /**
     * @dataProvider provideSwitchStates
     */
    public function testANonDefaultBillingAddressKeepsItsType(bool $billingAddressAsShippingAddress): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 6, AddressTypeEnum::INVOICE, false);

        $this->buildUpdater()->update($businessEntity, new BusinessEntityAddressCollection(
            $billingAddressAsShippingAddress,
            [new ExistingBusinessEntityAddress(5, true), new ExistingBusinessEntityAddress(6, false)],
            [],
        ));

        $this->assertSame(
            ['id_address' => 6, 'address_type' => 'invoice', 'is_default' => false],
            $businessEntity->getAddressValues()[1]
        );
    }

    public function testItUnlinksLeftOutAddressesWithoutDeletingThem(): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 6, AddressTypeEnum::INVOICE, false);
        $this->link($businessEntity, 7, AddressTypeEnum::DELIVERY, true);

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->never())->method('delete');

        $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
            true,
            [new ExistingBusinessEntityAddress(5, true)],
            [],
        ));

        $this->assertSame([
            ['id_address' => 5, 'address_type' => 'both', 'is_default' => true],
        ], $businessEntity->getAddressValues());
    }

    /**
     * @dataProvider provideAddressesNotLinkedOnTheSubmittedSide
     */
    public function testItRejectsAnAddressNotLinkedOnTheSubmittedSideBeforeCreatingAny(
        bool $billingAddressAsShippingAddress,
        ExistingBusinessEntityAddress $billingAddress,
        ExistingBusinessEntityAddress $shippingAddress,
    ): void {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 7, AddressTypeEnum::DELIVERY, true);
        $storedAddresses = $businessEntity->getAddressValues();

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->never())->method('add');

        try {
            $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
                $billingAddressAsShippingAddress,
                [$billingAddress, $this->newBillingAddress(false)],
                [$shippingAddress],
            ));
            $this->fail(sprintf('A %s should have been thrown.', BusinessEntityAddressNotFoundException::class));
        } catch (BusinessEntityAddressNotFoundException) {
            $this->assertSame($storedAddresses, $businessEntity->getAddressValues());
        }
    }

    /**
     * @return iterable<string, array{bool, ExistingBusinessEntityAddress, ExistingBusinessEntityAddress}>
     */
    public static function provideAddressesNotLinkedOnTheSubmittedSide(): iterable
    {
        yield 'unknown address' => [false, new ExistingBusinessEntityAddress(5, true), new ExistingBusinessEntityAddress(99, true)];
        yield 'delivery address submitted as billing' => [true, new ExistingBusinessEntityAddress(7, true), new ExistingBusinessEntityAddress(7, false)];
        yield 'billing address submitted as shipping' => [false, new ExistingBusinessEntityAddress(5, true), new ExistingBusinessEntityAddress(5, true)];
    }

    /**
     * @dataProvider provideFailures
     */
    public function testItDeletesTheAddressesItCreatedAndLeavesTheEntityUntouchedWhenACreationFails(Throwable $failure): void
    {
        $businessEntity = new BusinessEntity();
        $this->link($businessEntity, 5, AddressTypeEnum::INVOICE, true);
        $this->link($businessEntity, 6, AddressTypeEnum::DELIVERY, true);
        $storedAddresses = $businessEntity->getAddressValues();

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willReturnOnConsecutiveCalls(
            new AddressId(101),
            $this->throwException($failure),
        );
        $addressRepository->expects($this->once())->method('delete')->with(new AddressId(101));

        try {
            $this->buildUpdater($addressRepository)->update($businessEntity, new BusinessEntityAddressCollection(
                true,
                [new ExistingBusinessEntityAddress(5, true), $this->newBillingAddress(false)],
                [$this->newShippingAddress(false)],
            ));
            $this->fail(sprintf('A %s should have been thrown.', UnableToCreateBusinessEntityAddress::class));
        } catch (UnableToCreateBusinessEntityAddress) {
            $this->assertSame($storedAddresses, $businessEntity->getAddressValues());
        }
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function provideFailures(): iterable
    {
        yield 'legacy exception' => [new CoreException('The legacy address could not be written')];
        yield 'PHP error' => [new TypeError('Unexpected value type')];
    }

    public function testItCopiesTheSubmittedFieldsIntoTheCreatedAddress(): void
    {
        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->once())
            ->method('add')
            ->with($this->callback(static function (Address $address): bool {
                return 21 === $address->id_country
                    && 'Head office' === $address->alias
                    && '1 rue de la Paix' === $address->address1
                    && 'Bâtiment B' === $address->address2
                    && 'Paris' === $address->city
                    && '75002' === $address->postcode
                    && 44 === $address->id_state
                    && '0102030405' === $address->phone
                    && '0605040302' === $address->phone_mobile
                    && '12345678A' === $address->dni;
            }))
            ->willReturn(new AddressId(101));

        $this->buildUpdater($addressRepository)->update(new BusinessEntity(), new BusinessEntityAddressCollection(
            true,
            [new BusinessEntityBillingAddress('Head office', '1 rue de la Paix', 'Bâtiment B', 'Paris', '75002', 21, true, 44, '0102030405', '0605040302', '12345678A')],
            [],
        ));
    }

    /**
     * @dataProvider provideFailures
     */
    public function testDeletingAddressesGoesOnAfterAFailureAndLogsIt(Throwable $failure): void
    {
        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->exactly(2))
            ->method('delete')
            ->willReturnCallback(static function (AddressId $addressId) use ($failure): void {
                if (101 === $addressId->getValue()) {
                    throw $failure;
                }
            });

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->anything(), $this->callback(static fn (array $context): bool => 101 === $context['object_id']));

        $this->buildUpdater($addressRepository, $logger)->deleteAddresses([new AddressId(101), new AddressId(102)]);
    }

    public function testDeletingAddressesGoesOnWhenTheFailureCannotBeLogged(): void
    {
        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->expects($this->exactly(2))
            ->method('delete')
            ->willThrowException(new CoreException('Failed to delete address'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))
            ->method('error')
            ->willThrowException(new RuntimeException('Log table locked'));

        $this->buildUpdater($addressRepository, $logger)->deleteAddresses([new AddressId(101), new AddressId(102)]);
    }

    private function buildUpdater(?AddressRepository $addressRepository = null, ?LoggerInterface $logger = null): BusinessEntityAddressUpdater
    {
        return new BusinessEntityAddressUpdater(
            $addressRepository ?? $this->createMock(AddressRepository::class),
            $logger ?? $this->createMock(LoggerInterface::class),
        );
    }

    private function link(BusinessEntity $businessEntity, int $addressId, AddressTypeEnum $addressType, bool $isDefault): void
    {
        $businessEntity->addBusinessEntityAddress((new BusinessEntityAddress())
            ->setAddressId($addressId)
            ->setAddressType($addressType)
            ->setIsDefault($isDefault));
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

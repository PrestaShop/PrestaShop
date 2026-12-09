<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\EditBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\BusinessEntityFormDataHandler;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityGeneralInformationType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityIdentifierType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityType;

class BusinessEntityFormDataHandlerTest extends TestCase
{
    private const GENERAL_INFORMATION_DATA = [
        BusinessEntityGeneralInformationType::FIELD_NAME => 'Edited Entity',
        BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'Edited Legal',
        BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => 'EXT-010-B',
        BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => true,
        BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::ACTIVE,
        BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => '9',
    ];

    private const IDENTIFIERS_DATA = [
        BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
            [
                BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '4',
                BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901',
            ],
        ],
    ];

    public function testItMapsTheSubmittedGeneralInformationOntoTheEditCommand(): void
    {
        $command = $this->handleUpdate([
            BusinessEntityGeneralInformationType::FIELD_NAME => 'Edited Entity',
            BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'Edited Legal',
            BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => 'EXT-010-B',
            BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => true,
            BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::ACTIVE,
            BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => '9',
        ]);

        $this->assertSame(7, $command->getBusinessEntityId()->getValue());
        $this->assertSame('Edited Entity', $command->getName());
        $this->assertSame('Edited Legal', $command->getLegalName());
        $this->assertSame('EXT-010-B', $command->getExternalRef());
        $this->assertTrue($command->getDeliveryAuthorized());
        $this->assertSame(BusinessEntityStatus::ACTIVE, $command->getStatus());
        $this->assertSame(9, $command->getCustomerGroupId());
    }

    /**
     * Boundary guard, not a bug fix: on the form path Symfony already normalises the empty optional
     * field to NULL (pinned by BusinessEntityGeneralInformationTypeTest), so this only covers
     * non-form callers such as the API or an import handing over an empty string.
     */
    public function testItSendsAnEmptiedExternalRefAsNull(): void
    {
        $command = $this->handleUpdate([
            BusinessEntityGeneralInformationType::FIELD_NAME => 'Edited Entity',
            BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'Edited Legal',
            BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => '',
            BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => false,
            BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::PENDING,
            BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => 3,
        ]);

        $this->assertNull($command->getExternalRef());
    }

    public function testItForwardsAnAlreadyNullExternalRefUntouched(): void
    {
        $command = $this->handleUpdate([
            BusinessEntityGeneralInformationType::FIELD_NAME => 'Edited Entity',
            BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'Edited Legal',
            BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => null,
            BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => false,
            BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::PENDING,
            BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => 3,
        ]);

        $this->assertNull($command->getExternalRef());
    }

    public function testItSetsTheSubmittedIdentifiersBeforeEditingTheEntity(): void
    {
        $shopConstraint = ShopConstraint::shop(2);

        [, $identifiersCommand, $editCommand] = $this->dispatchUpdate([
            BusinessEntityGeneralInformationType::FIELD_NAME => 'Edited Entity',
            BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'Edited Legal',
            BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => 'EXT-010-B',
            BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => true,
            BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::ACTIVE,
            BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => '9',
            BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                [
                    BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '4',
                    BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901',
                ],
                [
                    BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '11',
                    BusinessEntityIdentifierType::FIELD_VALUE => '12-3456789',
                ],
            ],
        ], [], $shopConstraint);

        $this->assertInstanceOf(SetBusinessEntityIdentifiersCommand::class, $identifiersCommand);
        $this->assertInstanceOf(EditBusinessEntityCommand::class, $editCommand);
        $this->assertSame(7, $identifiersCommand->getBusinessEntityId()->getValue());
        $this->assertSame($shopConstraint, $identifiersCommand->getShopConstraint());
        $this->assertEquals(
            [new BusinessEntityIdentifierData(4, 'FR12345678901'), new BusinessEntityIdentifierData(11, '12-3456789')],
            $identifiersCommand->getIdentifiers()->toArray()
        );
    }

    public function testItMapsTheSubmittedIdentifiersOntoTheAddCommand(): void
    {
        $dispatched = null;

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('handle')
            ->willReturnCallback(function ($command) use (&$dispatched) {
                $dispatched = $command;

                return new BusinessEntityId(12);
            });

        $handler = new BusinessEntityFormDataHandler($commandBus, $this->createMock(ShopContext::class));
        $handler->create([
            BusinessEntityType::GENERAL_INFORMATION => [
                BusinessEntityGeneralInformationType::FIELD_NAME => 'New Entity',
                BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME => 'New Legal',
                BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF => null,
                BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED => true,
                BusinessEntityGeneralInformationType::FIELD_STATUS => BusinessEntityStatus::ACTIVE,
                BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID => '3',
                BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                    [
                        BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '4',
                        BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901',
                    ],
                    [
                        BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '11',
                        BusinessEntityIdentifierType::FIELD_VALUE => '12-3456789',
                    ],
                ],
            ],
            BusinessEntityType::SHOP_ID => 1,
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => true,
            BusinessEntityType::BILLING_ADDRESS_TYPE => [
                [
                    BusinessEntityAddressType::FIELD_ALIAS => 'Billing',
                    BusinessEntityAddressType::FIELD_ADDRESS_1 => '1 Main St',
                    BusinessEntityAddressType::FIELD_CITY => 'Paris',
                    BusinessEntityAddressType::FIELD_POSTCODE => '75001',
                    BusinessEntityAddressType::FIELD_COUNTRY_ID => '8',
                ],
            ],
            BusinessEntityType::DEFAULT_BILLING_ADDRESS => 0,
        ]);

        $this->assertInstanceOf(AddBusinessEntityCommand::class, $dispatched);

        $identifiers = $dispatched->getIdentifiers()->toArray();

        $this->assertCount(2, $identifiers);
        $this->assertSame(4, $identifiers[0]->getBusinessIdentifierId());
        $this->assertSame('FR12345678901', $identifiers[0]->getValue());
        $this->assertSame(11, $identifiers[1]->getBusinessIdentifierId());
        $this->assertSame('12-3456789', $identifiers[1]->getValue());
    }

    public function testItMapsTheLinkedAndNewAddressesOntoTheSetAddressesCommand(): void
    {
        $command = $this->handleAddressUpdate(
            [
                BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => false,
                BusinessEntityType::BILLING_ADDRESS_TYPE => [
                    0 => [BusinessEntityAddressType::FIELD_ADDRESS_ID => '9'],
                    3 => [
                        BusinessEntityAddressType::FIELD_ALIAS => 'London office',
                        BusinessEntityAddressType::FIELD_DNI => '12345678A',
                        BusinessEntityAddressType::FIELD_ADDRESS_1 => '1 King Street',
                        BusinessEntityAddressType::FIELD_CITY => 'London',
                        BusinessEntityAddressType::FIELD_POSTCODE => 'EC2V 8AU',
                        BusinessEntityAddressType::FIELD_COUNTRY_ID => '17',
                    ],
                ],
                BusinessEntityType::DEFAULT_BILLING_ADDRESS => '3',
                BusinessEntityType::SHIPPING_ADDRESS_TYPE => [
                    0 => [BusinessEntityAddressType::FIELD_ADDRESS_ID => '13'],
                    1 => [BusinessEntityAddressType::FIELD_ADDRESS_ID => '14'],
                ],
                BusinessEntityType::DEFAULT_SHIPPING_ADDRESS => '1',
            ]
        );

        $addresses = $command->getAddresses();
        $this->assertFalse($addresses->isBillingAddressAsShippingAddress());

        [$linkedBilling, $newBilling] = $addresses->getBillingAddresses();
        $this->assertInstanceOf(ExistingBusinessEntityAddress::class, $linkedBilling);
        $this->assertSame(9, $linkedBilling->getAddressId()->getValue());
        $this->assertFalse($linkedBilling->isDefault());
        $this->assertInstanceOf(BusinessEntityBillingAddress::class, $newBilling);
        $this->assertSame('London office', $newBilling->getAlias());
        $this->assertSame(17, $newBilling->getCountryId()->getValue());
        $this->assertSame('12345678A', $newBilling->getDni());
        $this->assertTrue($newBilling->isDefault());

        [$firstShipping, $secondShipping] = $addresses->getShippingAddresses();
        $this->assertInstanceOf(ExistingBusinessEntityAddress::class, $firstShipping);
        $this->assertSame(13, $firstShipping->getAddressId()->getValue());
        $this->assertFalse($firstShipping->isDefault());
        $this->assertInstanceOf(ExistingBusinessEntityAddress::class, $secondShipping);
        $this->assertSame(14, $secondShipping->getAddressId()->getValue());
        $this->assertTrue($secondShipping->isDefault());
    }

    public function testANewShippingAddressIsAShippingAddressOnTheSetAddressesCommand(): void
    {
        $command = $this->handleAddressUpdate(
            [
                BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => true,
                BusinessEntityType::BILLING_ADDRESS_TYPE => [[BusinessEntityAddressType::FIELD_ADDRESS_ID => '9']],
                BusinessEntityType::DEFAULT_BILLING_ADDRESS => '0',
                BusinessEntityType::SHIPPING_ADDRESS_TYPE => [
                    [
                        BusinessEntityAddressType::FIELD_ALIAS => 'Rotterdam warehouse',
                        BusinessEntityAddressType::FIELD_ADDRESS_1 => '1 Waalhaven',
                        BusinessEntityAddressType::FIELD_CITY => 'Rotterdam',
                        BusinessEntityAddressType::FIELD_POSTCODE => '3089 JH',
                        BusinessEntityAddressType::FIELD_COUNTRY_ID => '13',
                    ],
                ],
                BusinessEntityType::DEFAULT_SHIPPING_ADDRESS => '0',
            ]
        );

        $addresses = $command->getAddresses();
        $this->assertTrue($addresses->isBillingAddressAsShippingAddress());
        $this->assertInstanceOf(BusinessEntityShippingAddress::class, $addresses->getShippingAddresses()[0]);
    }

    public function testAnEmptyAddressIdIsANewAddressOnTheSetAddressesCommand(): void
    {
        $command = $this->handleAddressUpdate(
            [
                BusinessEntityType::BILLING_ADDRESS_TYPE => [
                    [
                        BusinessEntityAddressType::FIELD_ADDRESS_ID => '',
                        BusinessEntityAddressType::FIELD_ALIAS => 'Lille office',
                        BusinessEntityAddressType::FIELD_ADDRESS_1 => '4 Branch St',
                        BusinessEntityAddressType::FIELD_CITY => 'Lille',
                        BusinessEntityAddressType::FIELD_POSTCODE => '59000',
                        BusinessEntityAddressType::FIELD_COUNTRY_ID => '8',
                    ],
                ],
            ]
        );

        $this->assertInstanceOf(BusinessEntityBillingAddress::class, $command->getAddresses()->getBillingAddresses()[0]);
    }

    public function testItDispatchesTheAddressesBeforeTheIdentifiersAndTheEdit(): void
    {
        $shopConstraint = ShopConstraint::shop(2);
        $dispatched = $this->dispatchUpdate(self::GENERAL_INFORMATION_DATA, [], $shopConstraint);

        $this->assertCount(3, $dispatched);
        $this->assertInstanceOf(SetBusinessEntityAddressesCommand::class, $dispatched[0]);
        $this->assertInstanceOf(SetBusinessEntityIdentifiersCommand::class, $dispatched[1]);
        $this->assertInstanceOf(EditBusinessEntityCommand::class, $dispatched[2]);
        $this->assertSame(7, $dispatched[0]->getBusinessEntityId()->getValue());
        $this->assertSame($shopConstraint, $dispatched[0]->getShopConstraint());
    }

    public function testNothingElseIsDispatchedWhenTheAddressesCannotBeSaved(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('handle')
            ->with($this->isInstanceOf(SetBusinessEntityAddressesCommand::class))
            ->willThrowException(new CannotUpdateBusinessEntityException());

        $this->expectException(CannotUpdateBusinessEntityException::class);

        $handler = new BusinessEntityFormDataHandler($commandBus, $this->createMock(ShopContext::class));
        $handler->update(7, [
            BusinessEntityType::GENERAL_INFORMATION => self::GENERAL_INFORMATION_DATA + self::IDENTIFIERS_DATA,
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => false,
        ]);
    }

    public function testInvalidAddressesDispatchNothing(): void
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->never())->method('handle');

        $this->expectException(BusinessEntityBillingAddressConstraintException::class);
        $this->expectExceptionCode(BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS_USED_AS_SHIPPING);

        $handler = new BusinessEntityFormDataHandler($commandBus, $this->createMock(ShopContext::class));
        $handler->update(7, [
            BusinessEntityType::GENERAL_INFORMATION => self::GENERAL_INFORMATION_DATA + self::IDENTIFIERS_DATA,
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => true,
            BusinessEntityType::BILLING_ADDRESS_TYPE => [],
        ]);
    }

    /**
     * @param array<string, mixed> $generalInformationData
     */
    private function handleUpdate(array $generalInformationData): EditBusinessEntityCommand
    {
        $command = $this->dispatchUpdate($generalInformationData, [])[2];
        $this->assertInstanceOf(EditBusinessEntityCommand::class, $command);

        return $command;
    }

    /**
     * @param array<string, mixed> $addressData
     */
    private function handleAddressUpdate(array $addressData): SetBusinessEntityAddressesCommand
    {
        $command = $this->dispatchUpdate(self::GENERAL_INFORMATION_DATA, $addressData)[0];
        $this->assertInstanceOf(SetBusinessEntityAddressesCommand::class, $command);

        return $command;
    }

    /**
     * @param array<string, mixed> $generalInformationData
     * @param array<string, mixed> $addressData
     *
     * @return array<int, object>
     */
    private function dispatchUpdate(array $generalInformationData, array $addressData, ?ShopConstraint $shopConstraint = null): array
    {
        $generalInformationData += self::IDENTIFIERS_DATA;

        $dispatched = [];

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->exactly(3))
            ->method('handle')
            ->willReturnCallback(function ($command) use (&$dispatched) {
                $dispatched[] = $command;

                return null;
            });

        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('getShopConstraint')->willReturn($shopConstraint ?? ShopConstraint::shop(1));

        $handler = new BusinessEntityFormDataHandler($commandBus, $shopContext);
        $handler->update(7, [BusinessEntityType::GENERAL_INFORMATION => $generalInformationData] + $addressData + [
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => true,
            BusinessEntityType::BILLING_ADDRESS_TYPE => [[BusinessEntityAddressType::FIELD_ADDRESS_ID => '9']],
            BusinessEntityType::DEFAULT_BILLING_ADDRESS => '0',
            BusinessEntityType::SHIPPING_ADDRESS_TYPE => [],
            BusinessEntityType::DEFAULT_SHIPPING_ADDRESS => '0',
        ]);

        return $dispatched;
    }
}

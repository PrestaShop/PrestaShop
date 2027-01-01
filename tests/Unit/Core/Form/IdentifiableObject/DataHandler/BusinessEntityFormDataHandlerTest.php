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
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\BusinessEntityFormDataHandler;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityGeneralInformationType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityIdentifierType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityType;

class BusinessEntityFormDataHandlerTest extends TestCase
{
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

        [$identifiersCommand, $editCommand] = $this->dispatchUpdate([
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
        ], $shopConstraint);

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
            ->willReturnCallback(function ($command) use (&$dispatched): BusinessEntityId {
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

    /**
     * @param array<string, mixed> $generalInformationData
     */
    private function handleUpdate(array $generalInformationData): EditBusinessEntityCommand
    {
        $dispatched = $this->dispatchUpdate($generalInformationData, ShopConstraint::shop(1));

        $this->assertInstanceOf(EditBusinessEntityCommand::class, $dispatched[1]);

        return $dispatched[1];
    }

    /**
     * @param array<string, mixed> $generalInformationData
     *
     * @return array<object>
     */
    private function dispatchUpdate(array $generalInformationData, ShopConstraint $shopConstraint): array
    {
        $generalInformationData += [
            BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                [
                    BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '4',
                    BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901',
                ],
            ],
        ];

        $dispatched = [];

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->exactly(2))
            ->method('handle')
            ->willReturnCallback(function ($command) use (&$dispatched) {
                $dispatched[] = $command;

                return null;
            });

        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('getShopConstraint')->willReturn($shopConstraint);

        $handler = new BusinessEntityFormDataHandler($commandBus, $shopContext);
        $handler->update(7, [BusinessEntityType::GENERAL_INFORMATION => $generalInformationData]);

        return $dispatched;
    }
}

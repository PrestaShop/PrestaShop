<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\AddCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\EditCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\SetCarrierRangesCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\SetCarrierTaxRuleGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\CarrierId;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\OutOfRangeBehavior;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\ShippingMethod;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\CarrierFormDataHandler;

class CarrierFormDataHandlerTest extends TestCase
{
    /**
     * @var object[]
     */
    private array $handledCommands = [];

    private CarrierFormDataHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        // Each command returns a new carrier ID, as it does when the edited carrier has orders.
        $commandBus = $this->createStub(CommandBusInterface::class);
        $commandBus->method('handle')->willReturnCallback(function (object $command): CarrierId {
            $this->handledCommands[] = $command;

            return new CarrierId(100 + count($this->handledCommands));
        });

        $this->handler = new CarrierFormDataHandler($commandBus);
    }

    public function testCreateSendsTheDeliveryTypeToTheAddCommand(): void
    {
        $this->handler->create($this->getFormData(['delivery_type' => 'pickup_point']));

        $this->assertInstanceOf(AddCarrierCommand::class, $this->handledCommands[0]);
        $this->assertSame('pickup_point', $this->handledCommands[0]->getDeliveryType()->getValue());
    }

    public function testCreateUsesUnspecifiedWhenTheKeyIsAbsent(): void
    {
        $this->handler->create($this->getFormData());

        $this->assertInstanceOf(AddCarrierCommand::class, $this->handledCommands[0]);
        $this->assertSame('unspecified', $this->handledCommands[0]->getDeliveryType()->getValue());
    }

    public function testUpdateSendsTheDeliveryTypeToTheEditCommand(): void
    {
        $this->handler->update(42, $this->getFormData(['delivery_type' => 'pickup_point']));

        $this->assertInstanceOf(EditCarrierCommand::class, $this->handledCommands[0]);
        $this->assertSame('pickup_point', $this->handledCommands[0]->getDeliveryType()->getValue());
    }

    public function testUpdateLeavesTheTypeUntouchedWhenTheKeyIsAbsent(): void
    {
        $this->handler->update(42, $this->getFormData());

        $this->assertInstanceOf(EditCarrierCommand::class, $this->handledCommands[0]);
        $this->assertNull($this->handledCommands[0]->getDeliveryType());
    }

    public function testUpdateKeepsTheCommandChain(): void
    {
        $carrierId = $this->handler->update(42, $this->getFormData(['delivery_type' => 'pickup_point']));

        $this->assertSame(
            [EditCarrierCommand::class, SetCarrierRangesCommand::class, SetCarrierTaxRuleGroupCommand::class],
            array_map(fn (object $command): string => $command::class, $this->handledCommands)
        );
        $this->assertSame(
            [42, 101, 102],
            array_map(fn (object $command): int => $command->getCarrierId()->getValue(), $this->handledCommands)
        );
        $this->assertSame(103, $carrierId);
    }

    private function getFormData(array $generalSettings = []): array
    {
        return [
            'general_settings' => $generalSettings + [
                'name' => 'Carrier name',
                'localized_delay' => [1 => 'Two days'],
                'grade' => 0,
                'active' => true,
                'group_access' => [1],
                'associated_shops' => [1],
                'logo' => null,
            ],
            'shipping_settings' => [
                'has_additional_handling_fee' => false,
                'is_free' => false,
                'shipping_method' => ShippingMethod::BY_PRICE,
                'range_behavior' => OutOfRangeBehavior::USE_HIGHEST_RANGE,
                'id_tax_rule_group' => 1,
                'zones' => [1],
            ],
            'size_weight_settings' => [
                'max_width' => 0,
                'max_height' => 0,
                'max_depth' => 0,
                'max_weight' => 0,
            ],
        ];
    }
}

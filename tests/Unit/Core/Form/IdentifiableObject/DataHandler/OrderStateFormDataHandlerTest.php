<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Command\AddOrderStateCommand;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Command\EditOrderStateCommand;
use PrestaShop\PrestaShop\Core\Domain\OrderState\ValueObject\OrderStateId;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\OrderStateFormDataHandler;

class OrderStateFormDataHandlerTest extends TestCase
{
    private const SUBMITTED_TEMPLATES = [1 => 'account', 2 => 'account'];

    public function testCreateSendsTheTemplatesWhenEmailsAreEnabled(): void
    {
        $command = $this->createOrderState(true);

        $this->assertSame(self::SUBMITTED_TEMPLATES, $command->getLocalizedTemplates());
    }

    public function testCreateIgnoresTheTemplatesWhenEmailsAreDisabled(): void
    {
        $command = $this->createOrderState(false);

        $this->assertSame([], $command->getLocalizedTemplates());
    }

    public function testUpdateSendsTheTemplatesWhenEmailsAreEnabled(): void
    {
        $command = $this->updateOrderState(true);

        $this->assertSame(self::SUBMITTED_TEMPLATES, $command->getTemplate());
    }

    public function testUpdateLeavesTheTemplatesUnchangedWhenEmailsAreDisabled(): void
    {
        $command = $this->updateOrderState(false);

        $this->assertNull($command->getTemplate());
        $this->assertFalse($command->isSendEmailEnabled());
    }

    private function createOrderState(bool $sendEmail): AddOrderStateCommand
    {
        $dispatchedCommand = null;
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->method('handle')->willReturnCallback(function (AddOrderStateCommand $command) use (&$dispatchedCommand): OrderStateId {
            $dispatchedCommand = $command;

            return new OrderStateId(42);
        });

        (new OrderStateFormDataHandler($bus))->create($this->getFormData($sendEmail));

        $this->assertInstanceOf(AddOrderStateCommand::class, $dispatchedCommand);

        return $dispatchedCommand;
    }

    private function updateOrderState(bool $sendEmail): EditOrderStateCommand
    {
        $dispatchedCommand = null;
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->method('handle')->willReturnCallback(function (EditOrderStateCommand $command) use (&$dispatchedCommand): void {
            $dispatchedCommand = $command;
        });

        (new OrderStateFormDataHandler($bus))->update(42, $this->getFormData($sendEmail));

        $this->assertInstanceOf(EditOrderStateCommand::class, $dispatchedCommand);

        return $dispatchedCommand;
    }

    private function getFormData(bool $sendEmail): array
    {
        return [
            'name' => [1 => 'Delivered', 2 => 'Livré'],
            'color' => '#108510',
            'loggable' => true,
            'invoice' => true,
            'hidden' => false,
            'send_email' => $sendEmail,
            'pdf_invoice' => false,
            'pdf_delivery' => false,
            'shipped' => true,
            'paid' => true,
            'delivery' => true,
            // The template select has no empty choice: the form always posts the first template of the list
            'template' => self::SUBMITTED_TEMPLATES,
            'icon' => null,
        ];
    }
}

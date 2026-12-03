<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Order\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Order\AbstractOrderHandler;
use PrestaShop\PrestaShop\Adapter\Order\OrderConfirmationSender;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\SendOrderConfirmationCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\CommandHandler\SendOrderConfirmationHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderEmailSendException;

/**
 * @internal
 */
#[AsCommandHandler]
final class SendOrderConfirmationHandler extends AbstractOrderHandler implements SendOrderConfirmationHandlerInterface
{
    public function __construct(private readonly OrderConfirmationSender $sender)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function handle(SendOrderConfirmationCommand $command): void
    {
        // Use the current status to determine whether to attach the invoice
        $order = $this->getOrder($command->getOrderId());
        if (!$this->sender->send($order, (bool) $order->getCurrentOrderState()?->pdf_invoice)) {
            throw new OrderEmailSendException('Failed to resend the order confirmation.', OrderEmailSendException::FAILED_RESEND);
        }
    }
}

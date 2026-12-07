<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Order;

use Carrier;
use Configuration;
use Order;
use OrderHistory;
use OrderState;
use PrestaShop\PrestaShop\Adapter\Carrier\TrackingUrlFormatter;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\ChangeOrderStatusException;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderException;
use PrestaShop\PrestaShop\Core\Domain\Order\ValueObject\OrderId;
use PrestaShop\PrestaShop\Core\Mutation\MutationTracker;
use PrestaShopBundle\Entity\MutationAction;

/**
 * @internal
 */
final class OrderStatusUpdater
{
    public function __construct(
        private readonly EmployeeContext $employeeContext,
        private readonly MutationTracker $mutationTracker,
    ) {
    }

    /**
     * Changes the order status, records its history and sends the configured status email.
     */
    public function update(Order $order, int $newStatusId): void
    {
        // Load the target order status.
        $orderState = new OrderState($newStatusId);
        if ($orderState->id !== $newStatusId) {
            throw new OrderException(sprintf('Order status with id "%s" was not found.', $newStatusId));
        }

        // An interrupted order creation can leave the order without a current status.
        $currentOrderState = $order->getCurrentOrderState();
        if (!empty($currentOrderState) && $currentOrderState->id == $orderState->id) {
            throw new OrderException('The order has already been assigned this status.');
        }

        // Record the employee responsible for the status change and reuse existing payments for orders without an invoice.
        $history = new OrderHistory();
        $history->id_order = $order->id;
        $history->id_employee = (int) $this->employeeContext->getEmployee()?->getId();
        $history->changeIdOrderState($newStatusId, $order, !$order->hasInvoice());

        // Include the carrier tracking link in the shipped status email.
        $templateVars = [];
        if ($history->id_order_state == Configuration::get('PS_OS_SHIPPING') && $order->getShippingNumber()) {
            $carrier = new Carrier($order->id_carrier, (int) $order->getAssociatedLanguage()->getId());
            $templateVars['{followup}'] = TrackingUrlFormatter::format($carrier->url, $order->getShippingNumber(), $order);
        }

        // Save the history and its status email before recording the API mutation.
        if (!$history->addWithemail(true, $templateVars)) {
            throw new ChangeOrderStatusException([], [new OrderId((int) $order->id)], [], 'Failed to update status or sent email when changing order status.');
        }

        $this->mutationTracker->addMutationForApiClient('order_history', (int) $history->id, MutationAction::CREATE);
    }
}

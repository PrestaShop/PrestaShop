<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\OrderMessage\CommandHandler;

use OrderMessage;
use PrestaShop\PrestaShop\Adapter\OrderMessage\AbstractOrderMessageHandler;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\OrderMessage\Command\EditOrderMessageCommand;
use PrestaShop\PrestaShop\Core\Domain\OrderMessage\CommandHandler\EditOrderMessageHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\OrderMessage\Exception\OrderMessageException;
use PrestaShop\PrestaShop\Core\Domain\OrderMessage\Exception\OrderMessageNameAlreadyUsedException;
use PrestaShop\PrestaShop\Core\Exception\TranslatedException;
use PrestaShopException;

/**
 * Handles editing order message using legacy object model
 *
 * @internal
 */
#[AsCommandHandler]
final class EditOrderMessageHandler extends AbstractOrderMessageHandler implements EditOrderMessageHandlerInterface
{
    /**
     * @param EditOrderMessageCommand $command
     */
    public function handle(EditOrderMessageCommand $command): void
    {
        // The name uniqueness check only makes sense when a name is being set: a partial edit may
        // change the message only, leaving the localized name null (which would break the foreach).
        if (null !== $command->getLocalizedName()) {
            $this->assertNameIsNotAlreadyUsed($command);
        }

        $orderMessage = $this->getOrderMessage($command->getOrderMessageId());

        if (null !== $command->getLocalizedName()) {
            $orderMessage->name = $command->getLocalizedName();
        }

        if (null !== $command->getLocalizedMessage()) {
            $orderMessage->message = $command->getLocalizedMessage();
        }

        try {
            // Validate the order message fields and report the first error.
            if (true !== ($error = $orderMessage->validateFields(false, true))
                || true !== ($error = $orderMessage->validateFieldsLang(false, true))) {
                throw new OrderMessageException('Order message contains invalid fields', 0, new TranslatedException((string) $error));
            }
        } catch (PrestaShopException $e) {
            throw new OrderMessageException('Order message contains invalid fields', 0, $e);
        }

        try {
            if (false === $orderMessage->update()) {
                throw new OrderMessageException(sprintf('Failed to update order message with id "%s"', $command->getOrderMessageId()->getValue()));
            }
        } catch (PrestaShopException $e) {
            throw new OrderMessageException(sprintf('Failed to update order message with id "%s"', $command->getOrderMessageId()->getValue()), 0, $e);
        }
    }

    private function assertNameIsNotAlreadyUsed(EditOrderMessageCommand $command): void
    {
        foreach ($command->getLocalizedName() as $langId => $langName) {
            $orderMessages = OrderMessage::getOrderMessages($langId);
            if (!is_array($orderMessages)) {
                continue;
            }
            foreach ($orderMessages as $orderMessage) {
                if ((int) $orderMessage['id_order_message'] === $command->getOrderMessageId()->getValue()) {
                    continue;
                }
                if ($orderMessage['name'] === $langName) {
                    throw new OrderMessageNameAlreadyUsedException(
                        $langName,
                        $langId,
                        'An order message already exists for this name'
                    );
                }
            }
        }
    }
}

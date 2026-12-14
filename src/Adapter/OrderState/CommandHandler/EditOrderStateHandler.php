<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\OrderState\CommandHandler;

use OrderState;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Adapter\OrderState\Validate\OrderStateValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Command\EditOrderStateCommand;
use PrestaShop\PrestaShop\Core\Domain\OrderState\CommandHandler\EditOrderStateHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\OrderState\Exception\OrderStateException;
use PrestaShop\PrestaShop\Core\Domain\OrderState\OrderStateFileUploaderInterface;
use PrestaShop\PrestaShop\Core\Exception\TranslatedException;

/**
 * Handles commands which edits given order state with provided data.
 *
 * @internal
 */
#[AsCommandHandler]
final class EditOrderStateHandler extends AbstractOrderStateHandler implements EditOrderStateHandlerInterface
{
    use LocalizedObjectModelTrait;

    /**
     * @var OrderStateFileUploaderInterface
     */
    protected $fileUploader;

    /**
     * @param OrderStateFileUploaderInterface $fileUploader
     */
    public function __construct(
        OrderStateFileUploaderInterface $fileUploader,
        private readonly OrderStateValidator $orderStateValidator,
    ) {
        $this->fileUploader = $fileUploader;
    }

    /**
     * {@inheritdoc}
     */
    public function handle(EditOrderStateCommand $command)
    {
        $orderStateId = $command->getOrderStateId();
        $orderState = new OrderState($orderStateId->getValue());

        $this->assertOrderStateWasFound($orderStateId, $orderState);

        // The templates are checked whatever the send e-mail flag, so that no invalid template can be stored and
        // then used once the e-mails are enabled by a later partial update
        if (null !== $command->getTemplate()) {
            $this->orderStateValidator->assertTemplatesExist($command->getTemplate());
        }

        $this->updateOrderStateWithCommandData($orderState, $command);

        $this->assertRequiredFieldsAreNotMissing($orderState);

        // Validate the order status fields and report the first error.
        if (true !== ($error = $orderState->validateFields(false, true))) {
            throw new OrderStateException('OrderState contains invalid field values', 0, new TranslatedException((string) $error));
        }

        if (false === $orderState->update()) {
            throw new OrderStateException('Failed to update order state');
        }

        if ($command->getFilePathName()) {
            $this->fileUploader->upload($command->getFilePathName(), $orderStateId->getValue(), $command->getFileSize());
        }
    }

    private function updateOrderStateWithCommandData(OrderState $orderState, EditOrderStateCommand $command)
    {
        $propertiesToUpdate = [];
        // The localized values are merged: a language absent from the command keeps its stored value
        if (null !== $command->getName()) {
            $this->fillLocalizedValues($orderState, 'name', $command->getName(), $propertiesToUpdate);
        }

        if (null !== $command->getColor()) {
            $orderState->color = $command->getColor();
        }

        if (null !== $command->isLoggable()) {
            $orderState->logable = $command->isLoggable();
        }

        if (null !== $command->isHidden()) {
            $orderState->hidden = $command->isHidden();
        }

        if (null !== $command->isInvoice()) {
            $orderState->invoice = $command->isInvoice();
        }

        if (null !== $command->isSendEmailEnabled()) {
            $orderState->send_email = $command->isSendEmailEnabled();
        }

        if (null !== $command->getTemplate()) {
            $this->fillLocalizedValues($orderState, 'template', $command->getTemplate(), $propertiesToUpdate);
        }

        if (null !== $command->isPdfInvoice()) {
            $orderState->pdf_invoice = $command->isPdfInvoice();
        }

        if (null !== $command->isPdfDelivery()) {
            $orderState->pdf_delivery = $command->isPdfDelivery();
        }

        if (null !== $command->isShipped()) {
            $orderState->shipped = $command->isShipped();
        }

        if (null !== $command->isPaid()) {
            $orderState->paid = $command->isPaid();
        }

        if (null !== $command->isDelivery()) {
            $orderState->delivery = $command->isDelivery();
        }
    }
}

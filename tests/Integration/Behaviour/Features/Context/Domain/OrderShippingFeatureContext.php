<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Order;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\ChangeOrderDeliveryAddressCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\ChangeOrderInvoiceAddressCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\UpdateOrderShippingDetailsCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Query\GetOrderForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderCarrierForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderForViewing;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\CarrierByReferenceChoiceProvider;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\SharedStorage;

class OrderShippingFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @When I update order :orderReference Tracking number to :trackingNumber and Carrier to :carrier
     * @When I update order :orderReference Tracking number to :trackingNumber and Carrier to :carrier with in-transit email :sendInTransitEmail and mark as shipped :setShippedState
     *
     * @param string $orderReference
     * @param string $trackingNumber
     * @param string $carrierReference
     * @param bool $sendInTransitEmail
     * @param bool $setShippedState
     */
    public function updateOrderTrackingNumberToAndCarrierTo(
        string $orderReference,
        string $trackingNumber,
        string $carrierReference,
        bool $sendInTransitEmail = true,
        bool $setShippedState = false,
    ): void {
        // Submit the tracking number and selected options for the current order carrier.
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $order = new Order($orderId);

        $newCarrierId = SharedStorage::getStorage()->get($carrierReference);

        $this->getCommandBus()->handle(
            new UpdateOrderShippingDetailsCommand(
                $orderId,
                $order->getIdOrderCarrier(),
                $newCarrierId,
                $trackingNumber,
                $setShippedState,
                $sendInTransitEmail,
            )
        );
    }

    /**
     * @Given the test mailbox is empty
     */
    public function emptyTestMailbox(): void
    {
        $this->getMailDevClient()->deleteAllEmails();
    }

    /**
     * @Then the test mailbox receives a package in transit email for :email with the tracking link :trackingUrl
     */
    public function assertInTransitEmail(string $email, string $trackingUrl): void
    {
        // Check the recipient, subject, and tracking link of the delivered message.
        $emails = $this->getMailDevClient()->waitForEmails(1);
        Assert::assertCount(1, $emails);
        Assert::assertSame($email, $emails[0]['to'][0]['address']);
        Assert::assertStringContainsString('Package in transit', $emails[0]['subject']);
        Assert::assertStringContainsString($trackingUrl, $emails[0]['html']);
    }

    /**
     * @Then the test mailbox still contains :emailCount email(s)
     */
    public function assertNoAdditionalEmails(int $emailCount): void
    {
        // Allow MailDev time to list any message accepted by its SMTP server.
        $emails = $this->getMailDevClient()->waitForEmails($emailCount + 1);
        Assert::assertCount($emailCount, $emails);
    }

    /**
     * @Then order :orderReference has Carrier :carrier
     *
     * @param string $orderReference
     * @param string $carrier
     *
     * @throws RuntimeException
     */
    public function orderHasCarrier(string $orderReference, string $carrier)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $carrierId = $this->getCarrierId($carrier);

        /** @var OrderCarrierForViewing[] $orderCarriersForViewing */
        $orderCarriersForViewing = $this->getOrderCarriersForViewing($orderId);
        $carrierIdFromDb = $orderCarriersForViewing[0]->getCarrierId();

        if ($carrierId !== $carrierIdFromDb) {
            $msg = 'Order [' . $orderId . '] carrier id is not equal to [' . $carrierId . '] ';
            $msg .= 'Received [' . $carrierIdFromDb . '] ';
            throw new RuntimeException($msg);
        }
    }

    /**
     * @param string $carrier
     *
     * @return int
     *
     * @throws RuntimeException
     */
    private function getCarrierId(string $carrier)
    {
        /** @var CarrierByReferenceChoiceProvider $carrierChoiceProvider */
        $carrierChoiceProvider = $this->getContainer()
            ->get('prestashop.core.form.choice_provider.carrier_by_reference_id');
        $availableCarriers = $carrierChoiceProvider->getChoices();

        if (isset($availableCarriers[$carrier])) {
            return (int) $availableCarriers[$carrier];
        }
        throw new RuntimeException('Invalid carrier [' . $carrier . ']');
    }

    /**
     * @param int $orderId
     *
     * @return OrderCarrierForViewing[]
     */
    private function getOrderCarriersForViewing(int $orderId): array
    {
        $orderForViewing = $this->getQueryBus()->handle(new GetOrderForViewing($orderId));
        $orderCarriersForViewing = $orderForViewing->getShipping()->getCarriers();

        if (count($orderCarriersForViewing) == 0) {
            $msg = 'Order [' . $orderId . '] has no carriers';
            throw new RuntimeException($msg);
        }

        return $orderCarriersForViewing;
    }

    /**
     * @Then order :orderReference has Tracking number :trackingNumber
     *
     * @param string $orderReference
     * @param string $trackingNumber
     *
     * @throws RuntimeException
     */
    public function orderHasTrackingNumber(string $orderReference, string $trackingNumber)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);

        $orderCarriersForViewing = $this->getOrderCarriersForViewing($orderId);
        $orderTrackingNumberFromDb = $orderCarriersForViewing[0]->getTrackingNumber();

        if ($trackingNumber !== $orderTrackingNumberFromDb) {
            $msg = 'Order [' . $orderId . '] tracking number is not equal to [' . $trackingNumber . '] ';
            $msg .= 'Received [' . $orderTrackingNumberFromDb . '] ';
            throw new RuntimeException($msg);
        }
    }

    /**
     * @When I change order :orderReference shipping address to :orderShippingAddress
     *
     * @param string $orderReference
     * @param string $orderShippingAddress
     */
    public function changeOrderShippingAddressTo(string $orderReference, string $orderShippingAddress)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $newDeliveryAddressId = (int) SharedStorage::getStorage()->get($orderShippingAddress);
        $this->getCommandBus()->handle(new ChangeOrderDeliveryAddressCommand($orderId, $newDeliveryAddressId));
    }

    /**
     * @When I change order :orderReference invoice address to :orderInvoiceAddress
     *
     * @param string $orderReference
     * @param string $orderInvoiceAddress
     */
    public function changeOrderInvoiceAddressTo(string $orderReference, string $orderInvoiceAddress)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $newInvoiceAddressId = (int) SharedStorage::getStorage()->get($orderInvoiceAddress);
        $this->getCommandBus()->handle(new ChangeOrderInvoiceAddressCommand($orderId, $newInvoiceAddressId));
    }

    /**
     * @Then order :orderReference shipping address should be :orderShippingAddress
     *
     * @param string $orderReference
     * @param string $orderShippingAddress
     */
    public function orderShippingAddressShouldBe(string $orderReference, string $orderShippingAddress)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $expectedShippingAddressId = (int) SharedStorage::getStorage()->get($orderShippingAddress);

        /** @var OrderForViewing $orderForViewing */
        $orderForViewing = $this->getQueryBus()->handle(new GetOrderForViewing($orderId));
        $orderShippingAddressId = $orderForViewing->getShippingAddress()->getAddressId();
        Assert::assertSame($expectedShippingAddressId, $orderShippingAddressId);
    }

    /**
     * @Then order :orderReference invoice address should be :orderInvoiceAddress
     *
     * @param string $orderReference
     * @param string $orderInvoiceAddress
     */
    public function orderInvoiceAddressShouldBe(string $orderReference, string $orderInvoiceAddress)
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $expectedInvoiceAddressId = (int) SharedStorage::getStorage()->get($orderInvoiceAddress);

        /** @var OrderForViewing $orderForViewing */
        $orderForViewing = $this->getQueryBus()->handle(new GetOrderForViewing($orderId));
        $orderInvoiceAddressId = $orderForViewing->getInvoiceAddress()->getAddressId();
        Assert::assertSame($expectedInvoiceAddressId, $orderInvoiceAddressId);
    }
}

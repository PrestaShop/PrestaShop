<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\pdf;

use Context;
use HTMLTemplateShipmentDeliverySlip;
use Order;
use OrderInvoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Entity\Shipment;
use PrestaShopCollection;

class HTMLTemplateShipmentDeliverySlipTest extends TestCase
{
    /**
     * Checks the shop address rendered in a shipment delivery slip.
     */
    #[DataProvider('provideInvoiceShopAddresses')]
    public function testItRendersTheShopAddress(?string $invoiceShopAddress): void
    {
        // Build a shipment for a sample order.
        $order = new Order(1);
        $shipment = $this->getMockBuilder(Shipment::class)->onlyMethods(['getId'])->getMock();
        $shipment->method('getId')->willReturn(1);
        $shipment->setAddressId((int) $order->id_address_delivery);
        $shipment->setCarrierId((int) $order->id_carrier);
        $shipment->setPackedAt(null);
        $shipment->setShippedAt(null);
        $shipment->setTrackingNumber(null);

        // Supply the invoice and its saved address when available.
        $invoice = false;
        if ($invoiceShopAddress !== null) {
            $invoice = new OrderInvoice();
            $invoice->shop_address = $invoiceShopAddress;
        }
        $invoices = $this->createMock(PrestaShopCollection::class);
        $invoices->method('getFirst')->willReturn($invoice);

        // Render the delivery slip with HTML address formatting enabled.
        $smarty = clone Context::getContext()->smarty;
        $smarty->escape_html = false;
        $template = new HTMLTemplateShipmentDeliverySlip([
            'shipment' => $shipment,
            'order' => $order,
            'order_invoice_collection' => $invoices,
        ], $smarty);

        // Check that the content contains the applicable shop address.
        $expectedAddress = $invoiceShopAddress ?: OrderInvoice::getCurrentFormattedShopAddress((int) $order->id_shop);
        self::assertNotSame('', $expectedAddress);
        self::assertStringContainsString($expectedAddress, $template->getContent());
    }

    /**
     * Provides invoice states and saved shop addresses for the delivery slip.
     */
    public static function provideInvoiceShopAddresses(): array
    {
        return [
            'no invoice' => [null],
            'invoice without a shop address' => [''],
            'invoice with a saved shop address' => ['Saved shop name<br />Saved shop street'],
        ];
    }
}

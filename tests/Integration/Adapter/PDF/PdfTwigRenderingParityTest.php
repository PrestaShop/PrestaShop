<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\PDF;

use Cache;
use Configuration;
use Context;
use DateTime;
use Doctrine\DBAL\Connection;
use Hook;
use HTMLTemplate;
use HTMLTemplateDeliverySlip;
use HTMLTemplateInvoice;
use HTMLTemplateOrderReturn;
use HTMLTemplateOrderSlip;
use HTMLTemplateShipmentDeliverySlip;
use Mail;
use Order;
use OrderInvoice;
use OrderReturn;
use OrderSlip;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\IssuePartialRefundCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\UpdateOrderStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\VoucherRefundType;
use PrestaShop\PrestaShop\Core\Domain\OrderReturnState\OrderReturnStateSettings;
use PrestaShop\PrestaShop\Core\PDF\Exception\PdfException;
use PrestaShop\PrestaShop\Core\PDF\PdfDocumentBuilderInterface;
use PrestaShop\PrestaShop\Core\PDF\PdfDocumentInterface;
use PrestaShopBundle\Entity\Shipment;
use PrestaShopBundle\Entity\ShipmentProduct;
use Product;
use Shop;
use Smarty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Utility\ContextMockerTrait;
use Tests\Resources\DatabaseDump;

/**
 * The Twig documents must print what the legacy Smarty templates print, for the same objects.
 */
class PdfTwigRenderingParityTest extends KernelTestCase
{
    use ContextMockerTrait;

    private const ORDER_ID = 1;

    private string $originalMailMethod;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        self::mockContext();
        // HTMLTemplateInvoice gets its services from the container of the context
        Context::getContext()->container = self::getContainer();
        // Set by the back office request listeners, used to format the prices of the Twig templates
        self::getContainer()->get('test_language_context_builder')->setLanguageId(1);
        self::getContainer()->get('test_language_context_builder')->setDefaultLanguageId(1);

        // Refunding notifies the customer; nothing here is about the email.
        $this->originalMailMethod = (string) Configuration::get('PS_MAIL_METHOD');
        Configuration::updateValue('PS_MAIL_METHOD', Mail::METHOD_DISABLE);
    }

    protected function tearDown(): void
    {
        Configuration::updateValue('PS_MAIL_METHOD', $this->originalMailMethod);
        DatabaseDump::restoreMatchingTables('/^order/');
        DatabaseDump::restoreTables(['configuration', 'stock_available', 'stock_mvt']);
        DatabaseDump::restoreMatchingTables('/^(customiz|shop|module|hook)/');
        Shop::resetStaticCache();
        // Db query results are cached for the whole process
        Cache::clean('*');

        parent::tearDown();
    }

    public function testInvoiceMatchesTheLegacyTemplate(): void
    {
        $orderInvoice = $this->markOrderAsPaid();

        $legacyTemplate = new HTMLTemplateInvoice($orderInvoice, $this->createLegacySmarty());
        $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.invoice')->build($orderInvoice, false);

        $this->assertDocumentMatchesLegacyTemplate($legacyTemplate, $orderInvoice, $document);
        self::assertSame($legacyTemplate->getFilename(), $document->getFilename());
    }

    public function testPartialCreditSlipMatchesTheLegacyTemplate(): void
    {
        $this->markOrderAsPaid();
        $orderSlip = $this->issuePartialRefund();

        $legacyTemplate = new HTMLTemplateOrderSlip($orderSlip, $this->createLegacySmarty());
        $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.order_slip')->build($orderSlip, false);

        $this->assertDocumentMatchesLegacyTemplate($legacyTemplate, $orderSlip, $document);
        self::assertSame($legacyTemplate->getFilename(), $document->getFilename());
    }

    public function testDeliverySlipMatchesTheLegacyTemplate(): void
    {
        $this->markOrderAsPaid();
        // The shipped status gives the invoice its delivery slip number
        $this->getCommandBus()->handle(new UpdateOrderStatusCommand(self::ORDER_ID, (int) Configuration::get('PS_OS_SHIPPING')));
        $orderInvoice = (new Order(self::ORDER_ID))->getInvoicesCollection()->getFirst();
        self::assertGreaterThan(0, (int) $orderInvoice->delivery_number);

        $legacyTemplate = new HTMLTemplateDeliverySlip($orderInvoice, $this->createLegacySmarty());
        $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.delivery_slip')->build($orderInvoice, false);

        $this->assertDocumentMatchesLegacyTemplate($legacyTemplate, $orderInvoice, $document);
        self::assertSame($legacyTemplate->getFilename(), $document->getFilename());
    }

    public function testOrderReturnMatchesTheLegacyTemplate(): void
    {
        $this->markOrderAsPaid();
        $orderReturn = $this->createOrderReturn();

        $legacyTemplate = new HTMLTemplateOrderReturn($orderReturn, $this->createLegacySmarty());
        $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.order_return')->build($orderReturn, false);

        $this->assertDocumentMatchesLegacyTemplate($legacyTemplate, $orderReturn, $document);
        self::assertSame($legacyTemplate->getFilename(), $document->getFilename());
    }

    public function testShipmentDeliverySlipMatchesTheLegacyTemplate(): void
    {
        $this->markOrderAsPaid();
        $order = new Order(self::ORDER_ID);

        $shipment = $this->getMockBuilder(Shipment::class)->onlyMethods(['getId'])->getMock();
        $shipment->method('getId')->willReturn(42113);
        $shipment->setOrderId((int) $order->id);
        $shipment->setAddressId((int) $order->id_address_delivery);
        $shipment->setCarrierId((int) $order->id_carrier);
        $shipment->setPackedAt(new DateTime('2026-12-01 10:00:00'));
        $shipment->setShippedAt(null);
        $shipment->setTrackingNumber('TRACK-42113');
        $shipment->addShipmentProduct((new ShipmentProduct())->setOrderDetailId((int) $order->getProductsDetail()[0]['id_order_detail'])->setQuantity(1));
        $shipmentData = ['shipment' => $shipment, 'order' => $order, 'order_invoice_collection' => $order->getInvoicesCollection()];

        $legacyTemplate = new HTMLTemplateShipmentDeliverySlip($shipmentData, $this->createLegacySmarty());
        $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.shipment_delivery_slip')->build($shipmentData, false);

        $this->assertDocumentMatchesLegacyTemplate($legacyTemplate, $shipmentData, $document);
        self::assertSame($legacyTemplate->getFilename(), $document->getFilename());
    }

    public function testInvoiceHooksAreExecutedInTheShopOfTheOrder(): void
    {
        $orderInvoice = $this->markOrderAsPaid();
        $orderShopId = (int) (new Order(self::ORDER_ID))->id_shop;

        // The employee works on another shop
        $otherShop = new Shop();
        $otherShop->name = 'Other shop';
        $otherShop->id_shop_group = 1;
        $otherShop->id_category = 2;
        $otherShop->theme_name = 'classic';
        $otherShop->add();
        $this->registerPdfHookShopTestModule([$orderShopId, (int) $otherShop->id]);
        $previousShop = Context::getContext()->shop;
        Context::getContext()->shop = $otherShop;
        Shop::setContext(Shop::CONTEXT_SHOP, (int) $otherShop->id);
        try {
            $content = $this->toText($this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.invoice')->build($orderInvoice, false)->getContent());
        } finally {
            Context::getContext()->shop = $previousShop;
            Shop::setContext(Shop::CONTEXT_SHOP, (int) $previousShop->id);
        }

        self::assertStringContainsString('Legal text of shop ' . $orderShopId, $content);
        self::assertStringContainsString('Invoice hook of shop ' . $orderShopId, $content);
    }

    public function testInvoiceWithASmartyInvoiceModelIsNotRenderedEmpty(): void
    {
        $orderInvoice = $this->markOrderAsPaid();
        // An invoice model a theme ships as pdf/invoice-custom.tpl
        Configuration::updateValue('PS_INVOICE_MODEL', 'invoice-custom');

        $this->expectException(PdfException::class);
        $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.invoice')->build($orderInvoice, false);
    }

    public function testCustomizedProductMatchesTheLegacyTemplates(): void
    {
        $this->addCustomizations();
        $orderInvoice = $this->markOrderAsPaid();

        $invoiceDocument = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.invoice')->build($orderInvoice, false);
        $this->assertDocumentMatchesLegacyTemplate(new HTMLTemplateInvoice($orderInvoice, $this->createLegacySmarty()), $orderInvoice, $invoiceDocument);
        self::assertStringContainsString('Engraving: Paul', $this->toText($invoiceDocument->getContent()));

        $orderSlip = $this->issuePartialRefund();
        $legacyTemplate = new HTMLTemplateOrderSlip($orderSlip, $this->createLegacySmarty());
        $legacyTemplate->assignHookData($orderSlip);
        $legacyTemplate->getHeader();
        $legacyContent = $this->toText($legacyTemplate->getContent());
        $content = $this->toText($this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.order_slip')->build($orderSlip, false)->getContent());

        // One row per customization, with the quantity it applies to
        self::assertStringContainsString('Engraving: Paul (2)', $content);
        self::assertStringContainsString('Engraving: Marie 1 image(s) (1)', $content);
        // The legacy credit slip prints a customization once per type of data it holds: a bug not to port
        $legacyBug = 'Engraving: Marie 1 image(s) Engraving: Marie 1 image(s)';
        self::assertStringContainsString($legacyBug, $legacyContent);
        self::assertSame(str_replace($legacyBug, 'Engraving: Marie 1 image(s)', $legacyContent), $content);
    }

    public function testThemeOverrideIsTakenFromTheShopOfTheOrder(): void
    {
        $orderInvoice = $this->markOrderAsPaid();
        $themeName = (new Shop((int) (new Order(self::ORDER_ID))->id_shop))->theme->getName();
        $overrideDir = _PS_ALL_THEMES_DIR_ . $themeName . '/pdf';
        self::assertDirectoryDoesNotExist($overrideDir);

        // The context shop runs another theme than the shop of the order
        $contextTheme = $this->createMock(Theme::class);
        $contextTheme->method('getName')->willReturn('another-theme');
        $contextShop = clone Context::getContext()->shop;
        $contextShop->theme = $contextTheme;
        $previousShop = Context::getContext()->shop;
        Context::getContext()->shop = $contextShop;

        $filesystem = new Filesystem();
        $filesystem->dumpFile($overrideDir . '/footer.html.twig', 'Footer of the order shop theme');
        try {
            $document = $this->getDocumentBuilder('prestashop.adapter.pdf.document_builder.invoice')->build($orderInvoice, false);
        } finally {
            $filesystem->remove($overrideDir);
            Context::getContext()->shop = $previousShop;
        }

        self::assertSame('Footer of the order shop theme', $document->getFooter());
    }

    private function assertDocumentMatchesLegacyTemplate(HTMLTemplate $legacyTemplate, mixed $object, PdfDocumentInterface $document): void
    {
        // Same order as PDF::render(): the header switches the shop context the content relies on
        $legacyTemplate->assignHookData($object);
        $legacyHeader = $legacyTemplate->getHeader();
        $legacyContent = $legacyTemplate->getContent();
        $legacyFooter = $legacyTemplate->getFooter();

        self::assertSame($this->toText($legacyHeader), $this->toText($document->getHeader()), 'header');
        self::assertSame($this->toText($legacyContent), $this->toText($document->getContent()), 'content');
        self::assertSame($this->toText($legacyFooter), $this->toText($document->getFooter()), 'footer');
    }

    /**
     * The markup of both stacks differs in its indentation: the printed text, line breaks included, is what must match.
     */
    private function toText(string $html): string
    {
        $html = preg_replace(['/<style\b.*?<\/style>/is', '/<br\s*\/?>/i'], ['', ' '], $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * The payment accepted status generates the invoice, and a paid order can be refunded.
     */
    private function markOrderAsPaid(): OrderInvoice
    {
        $this->getCommandBus()->handle(new UpdateOrderStatusCommand(self::ORDER_ID, (int) Configuration::get('PS_OS_PAYMENT')));

        $orderInvoice = (new Order(self::ORDER_ID))->getInvoicesCollection()->getFirst();
        self::assertInstanceOf(OrderInvoice::class, $orderInvoice);

        return $orderInvoice;
    }

    private function issuePartialRefund(): OrderSlip
    {
        $order = new Order(self::ORDER_ID);
        $orderDetail = $order->getProductsDetail()[0];

        $this->getCommandBus()->handle(new IssuePartialRefundCommand(
            self::ORDER_ID,
            [(int) $orderDetail['id_order_detail'] => ['quantity' => 1, 'amount' => '5.5']],
            '2',
            false,
            true,
            false,
            VoucherRefundType::PRODUCT_PRICES_EXCLUDING_VOUCHER_REFUND
        ));

        $orderSlips = $order->getOrderSlipsCollection();
        self::assertCount(1, $orderSlips);

        return $orderSlips->getFirst();
    }

    /**
     * Two customizations of the first product of the order: a text on 2 units, a text and a file on 1 unit.
     */
    private function addCustomizations(): void
    {
        Configuration::updateValue('PS_CUSTOMIZATION_FEATURE_ACTIVE', 1);
        $order = new Order(self::ORDER_ID);
        $orderDetail = $order->getProductsDetail()[0];
        $connection = $this->getConnection();

        $fieldIds = [];
        foreach ([Product::CUSTOMIZE_TEXTFIELD => 'Engraving', Product::CUSTOMIZE_FILE => 'Picture'] as $type => $name) {
            $connection->insert(_DB_PREFIX_ . 'customization_field', ['id_product' => (int) $orderDetail['product_id'], 'type' => $type, 'required' => 0]);
            $fieldIds[$type] = (int) $connection->lastInsertId();
            $connection->insert(_DB_PREFIX_ . 'customization_field_lang', ['id_customization_field' => $fieldIds[$type], 'id_lang' => 1, 'id_shop' => (int) $order->id_shop, 'name' => $name]);
        }

        foreach ([['Paul', 2, false], ['Marie', 1, true]] as [$text, $quantity, $withFile]) {
            $connection->insert(_DB_PREFIX_ . 'customization', [
                'id_product_attribute' => (int) $orderDetail['product_attribute_id'],
                'id_address_delivery' => (int) $order->id_address_delivery,
                'id_cart' => (int) $order->id_cart,
                'id_product' => (int) $orderDetail['product_id'],
                'quantity' => $quantity,
                'in_cart' => 1,
            ]);
            $customizationId = (int) $connection->lastInsertId();
            $connection->insert(_DB_PREFIX_ . 'customized_data', ['id_customization' => $customizationId, 'type' => Product::CUSTOMIZE_TEXTFIELD, '`index`' => $fieldIds[Product::CUSTOMIZE_TEXTFIELD], 'value' => $text]);
            if ($withFile) {
                $connection->insert(_DB_PREFIX_ . 'customized_data', ['id_customization' => $customizationId, 'type' => Product::CUSTOMIZE_FILE, '`index`' => $fieldIds[Product::CUSTOMIZE_FILE], 'value' => 'picture']);
            }
        }
        Cache::clean('*');
    }

    /**
     * Enables tests/Resources/modules/pdfhookshoptest on the given shops.
     *
     * @param int[] $shopIds
     */
    private function registerPdfHookShopTestModule(array $shopIds): void
    {
        $connection = $this->getConnection();
        $connection->insert(_DB_PREFIX_ . 'module', ['name' => 'pdfhookshoptest', 'active' => 1, 'version' => '1.0.0']);
        $moduleId = (int) $connection->lastInsertId();
        foreach ($shopIds as $shopId) {
            $this->enableModuleOnShop($moduleId, $shopId);
        }
        Cache::clean('*');
    }

    private function enableModuleOnShop(int $moduleId, int $shopId): void
    {
        $connection = $this->getConnection();
        $connection->insert(_DB_PREFIX_ . 'module_shop', ['id_module' => $moduleId, 'id_shop' => $shopId, 'enable_device' => 7]);
        foreach (['displayInvoiceLegalFreeText', 'displayPDFInvoice'] as $hookName) {
            $connection->insert(_DB_PREFIX_ . 'hook_module', ['id_module' => $moduleId, 'id_shop' => $shopId, 'id_hook' => (int) Hook::getIdByName($hookName), 'position' => 1]);
        }
    }

    private function createOrderReturn(): OrderReturn
    {
        $order = new Order(self::ORDER_ID);
        $orderDetailId = (int) $order->getProductsDetail()[0]['id_order_detail'];

        $orderReturn = new OrderReturn();
        $orderReturn->id_customer = (int) $order->id_customer;
        $orderReturn->id_order = (int) $order->id;
        $orderReturn->question = 'Too small';
        $orderReturn->state = OrderReturnStateSettings::STATE_WAITING_FOR_PACKAGE;
        $orderReturn->add();
        $orderReturn->addReturnDetail([$orderDetailId], [1]);

        return $orderReturn;
    }

    /**
     * Same Smarty settings as the legacy PDF class.
     */
    private function createLegacySmarty(): Smarty
    {
        $smarty = clone Context::getContext()->smarty;
        $smarty->escape_html = false;

        return $smarty;
    }

    private function getDocumentBuilder(string $serviceId): PdfDocumentBuilderInterface
    {
        return self::getContainer()->get($serviceId);
    }

    private function getConnection(): Connection
    {
        return self::getContainer()->get('doctrine.dbal.default_connection');
    }

    private function getCommandBus(): CommandBusInterface
    {
        return self::getContainer()->get('prestashop.core.command_bus');
    }
}

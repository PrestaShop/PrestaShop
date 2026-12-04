<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Order;

use Address;
use AddressFormat;
use Carrier;
use Cart;
use Configuration;
use Currency;
use Hook;
use Mail;
use Module;
use Order;
use PDF;
use PrestaShop\PrestaShop\Adapter\ContextStateManager;
use PrestaShop\PrestaShop\Adapter\MailTemplate\MailPartialTemplateRenderer;
use PrestaShop\PrestaShop\Adapter\Shipment\OrderShipmentService;
use PrestaShop\PrestaShop\Core\Addon\Module\ModuleManagerBuilder;
use Product;
use Shop;
use State;
use Tools;
use Validate;

/**
 * Sends the customer an order confirmation using the amounts and products saved on the order.
 */
final class OrderConfirmationSender
{
    public function __construct(
        private readonly ContextStateManager $contextStateManager,
        private readonly OrderShipmentService $shipmentService,
    ) {
    }

    /**
     * Send the confirmation with any additional template variables supplied by the payment module.
     */
    public function send(Order $order, bool $attachInvoice, array $extraVars = []): bool
    {
        // Find the customer who will receive the confirmation
        $customer = $order->getCustomer();
        if (!Validate::isLoadedObject($customer) || !Validate::isEmail($customer->email)) {
            return false;
        }

        // Render mail, module hooks and the invoice in the order's shop and language
        $context = $this->contextStateManager->getContext();
        $this->contextStateManager->saveCurrentContext();
        try {
            $this->contextStateManager->setShop(new Shop((int) $order->id_shop));
            $this->contextStateManager->setLanguage($order->getAssociatedLanguage());
            $this->contextStateManager->setCurrentLocale(null);
            $this->contextStateManager->setCurrency(new Currency((int) $order->id_currency, (int) $order->id_lang, (int) $order->id_shop));
            $this->contextStateManager->setCustomer($customer);
            $this->contextStateManager->setCart(new Cart((int) $order->id_cart));

            // Deliver the confirmation with any payment module overrides
            $variables = $this->getTemplateVariables($order);

            return (bool) Mail::send(
                (int) $order->id_lang,
                'order_conf',
                $context->getTranslator()->trans('Order confirmation', [], 'Emails.Subject', $context->language->locale),
                array_merge($variables, $extraVars),
                $customer->email,
                $customer->firstname . ' ' . $customer->lastname,
                null,
                null,
                $attachInvoice ? $this->getInvoiceAttachment($order) : null,
                null,
                _PS_MAIL_DIR_,
                false,
                (int) $order->id_shop
            );
        } finally {
            $this->contextStateManager->restorePreviousContext();
        }
    }

    /**
     * Build the confirmation template variables for the order and its addresses.
     */
    private function getTemplateVariables(Order $order): array
    {
        // Read the addresses and formatting settings in the order's language
        $context = $this->contextStateManager->getContext();
        $customer = $context->customer;
        $locale = Tools::getContextLocale($context);
        $translator = $context->getTranslator();
        $currencyCode = $context->currency->iso_code;
        $taxExcluded = $order->getTaxCalculationMethod() === PS_TAX_EXC;
        $invoice = new Address((int) $order->id_address_invoice, (int) $order->id_lang);
        $delivery = new Address((int) $order->id_address_delivery, (int) $order->id_lang);
        $invoiceState = $invoice->id_state ? new State((int) $invoice->id_state) : null;
        $deliveryState = $delivery->id_state ? new State((int) $delivery->id_state) : null;

        // Show the carriers assigned to the physical products
        $details = $order->getProductsDetail();
        $hasShipments = $this->shipmentService->orderHasShipment((int) $order->id);
        $carrierNames = '';
        foreach ($details as $detail) {
            if (empty($detail['is_virtual']) && empty($detail['download_hash'])) {
                $carrierNames = $hasShipments
                    ? implode(', ', array_column($this->shipmentService->getAllCarriersForOrder((int) $order->id), 'name'))
                    : (string) (new Carrier((int) $order->id_carrier))->name;
                break;
            }
        }

        // Read the purchased products and applied discounts from the order
        $products = $this->getProductRows($order, $details, $hasShipments);
        $discounts = [];
        foreach ($order->getCartRules() as $rule) {
            $amount = $taxExcluded ? $rule['value_tax_excl'] : $rule['value'];
            $discounts[] = [
                'voucher_name' => $rule['name'],
                'voucher_reduction' => ((float) $amount ? '-' : '') . $locale->formatPrice($amount, $currencyCode),
            ];
        }

        // Let modules adjust the product and discount lists before rendering the confirmation email
        Hook::exec('actionOrderConfirmationListsModifier', [
            'order' => $order,
            'products' => &$products,
            'discounts' => &$discounts,
        ]);

        // Prepare the mail partial renderer and address styles
        $renderer = new MailPartialTemplateRenderer($context->smarty);
        $addressStyles = [
            'firstname' => '<span style="font-weight:bold;">%s</span>',
            'lastname' => '<span style="font-weight:bold;">%s</span>',
        ];

        // Fill the placeholders shared by the HTML and text templates
        return [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{email}' => $customer->email,
            '{delivery_block_txt}' => AddressFormat::generateAddress($delivery, [], AddressFormat::FORMAT_NEW_LINE),
            '{invoice_block_txt}' => AddressFormat::generateAddress($invoice, [], AddressFormat::FORMAT_NEW_LINE),
            '{delivery_block_html}' => AddressFormat::generateAddress($delivery, [], '<br />', ' ', $addressStyles),
            '{invoice_block_html}' => AddressFormat::generateAddress($invoice, [], '<br />', ' ', $addressStyles),
            '{delivery_company}' => $delivery->company,
            '{delivery_firstname}' => $delivery->firstname,
            '{delivery_lastname}' => $delivery->lastname,
            '{delivery_address1}' => $delivery->address1,
            '{delivery_address2}' => $delivery->address2,
            '{delivery_city}' => $delivery->city,
            '{delivery_postal_code}' => $delivery->postcode,
            '{delivery_country}' => $delivery->country,
            '{delivery_state}' => $delivery->id_state ? $deliveryState->name : '',
            '{delivery_phone}' => ($delivery->phone) ? $delivery->phone : $delivery->phone_mobile,
            '{delivery_other}' => $delivery->other,
            '{invoice_company}' => $invoice->company,
            '{invoice_vat_number}' => $invoice->vat_number,
            '{invoice_firstname}' => $invoice->firstname,
            '{invoice_lastname}' => $invoice->lastname,
            '{invoice_address2}' => $invoice->address2,
            '{invoice_address1}' => $invoice->address1,
            '{invoice_city}' => $invoice->city,
            '{invoice_postal_code}' => $invoice->postcode,
            '{invoice_country}' => $invoice->country,
            '{invoice_state}' => $invoice->id_state ? $invoiceState->name : '',
            '{invoice_phone}' => ($invoice->phone) ? $invoice->phone : $invoice->phone_mobile,
            '{invoice_other}' => $invoice->other,
            '{order_name}' => $order->getUniqReference(),
            '{id_order}' => $order->id,
            '{date}' => Tools::displayDate($order->date_add, true),
            '{carrier}' => $carrierNames === '' ? $translator->trans('No carrier', [], 'Admin.Payment.Notification') : $carrierNames,
            '{payment}' => $order->payment,
            '{products}' => $products ? $renderer->renderForMailType('order_conf_product_list.tpl', Mail::TYPE_HTML, $context->language, $products) : '',
            '{products_txt}' => $products ? $renderer->renderForMailType('order_conf_product_list.txt', Mail::TYPE_TEXT, $context->language, $products) : '',
            '{discounts}' => $discounts ? $renderer->renderForMailType('order_conf_cart_rules.tpl', Mail::TYPE_HTML, $context->language, $discounts) : '',
            '{discounts_txt}' => $discounts ? $renderer->renderForMailType('order_conf_cart_rules.txt', Mail::TYPE_TEXT, $context->language, $discounts) : '',
            '{total_paid}' => $locale->formatPrice($order->total_paid, $currencyCode),
            '{total_paid_tax_excl}' => $locale->formatPrice($order->total_paid_tax_excl, $currencyCode),
            '{total_shipping_tax_excl}' => $locale->formatPrice($order->total_shipping_tax_excl, $currencyCode),
            '{total_shipping_tax_incl}' => $locale->formatPrice($order->total_shipping_tax_incl, $currencyCode),
            '{total_tax_paid}' => $locale->formatPrice($order->total_paid_tax_incl - $order->total_paid_tax_excl, $currencyCode),
            '{recycled_packaging_label}' => $order->recyclable ? $translator->trans('Yes', [], 'Shop.Theme.Global') : $translator->trans('No', [], 'Shop.Theme.Global'),
            '{message}' => $order->getFirstMessage(),
            '{total_products}' => $locale->formatPrice($taxExcluded ? $order->total_products : $order->total_products_wt, $currencyCode),
            '{total_discounts}' => $locale->formatPrice($taxExcluded ? $order->total_discounts_tax_excl : $order->total_discounts, $currencyCode),
            '{total_shipping}' => $locale->formatPrice($taxExcluded ? $order->total_shipping_tax_excl : $order->total_shipping, $currencyCode),
            '{total_wrapping}' => $locale->formatPrice($taxExcluded ? $order->total_wrapping_tax_excl : $order->total_wrapping, $currencyCode),
        ];
    }

    /**
     * Build one template row per order detail, including customizations and the shipment carrier.
     */
    private function getProductRows(Order $order, array $details, bool $hasShipments): array
    {
        // Select the recorded amounts matching the order's tax display method
        $context = $this->contextStateManager->getContext();
        $locale = Tools::getContextLocale($context);
        $currencyCode = $context->currency->iso_code;
        $taxExcluded = $order->getTaxCalculationMethod() === PS_TAX_EXC;
        $rows = [];
        foreach ($details as $detail) {
            $productId = (int) $detail['product_id'];
            $attributeId = (int) $detail['product_attribute_id'];
            $unitPrice = $taxExcluded ? $detail['unit_price_tax_excl'] : $detail['unit_price_tax_incl'];
            $totalPrice = $taxExcluded ? $detail['total_price_tax_excl'] : $detail['total_price_tax_incl'];
            $formattedUnitPrice = (float) $unitPrice ? $locale->formatPrice($unitPrice, $currencyCode) : '';

            // Format the purchased name, quantity, unit and total for this line
            $carrier = $hasShipments ? $this->shipmentService->getCarrierForProduct((int) $order->id, $productId) : null;
            $row = [
                'id_product' => $productId,
                'id_product_attribute' => $attributeId,
                'reference' => $detail['product_reference'],
                'name' => $detail['product_name'] . ($carrier ? $context->getTranslator()->trans(' - Carrier: %carrier_name%', ['%carrier_name%' => $carrier->name], 'Emails.Body') : ''),
                'price' => $locale->formatPrice($totalPrice, $currencyCode),
                'quantity' => $detail['product_quantity'],
                'unit_price' => $formattedUnitPrice,
                'unit_price_full' => $formattedUnitPrice !== '' ? trim($formattedUnitPrice . ' ' . $detail['unity']) : '',
                'customization' => $this->getCustomizations($order, $detail, (float) $unitPrice),
            ];

            // Let modules customize the email row using the purchased product data
            $product = array_merge($detail, [
                'id_product' => $productId,
                'id_product_attribute' => $attributeId,
                'name' => $detail['product_name'],
                'reference' => $detail['product_reference'],
                'quantity' => $detail['product_quantity'],
                'cart_quantity' => $detail['product_quantity'],
                'price' => $detail['unit_price_tax_excl'],
                'price_wt' => $detail['unit_price_tax_incl'],
            ]);
            Hook::exec('actionPaymentModuleProductVarTplAfter', ['product_var_tpl' => &$row, 'product' => $product, 'order' => $order, 'context' => $context]);
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Format the text, uploaded image count and quantity for a customized order line.
     */
    private function getCustomizations(Order $order, array $detail, float $unitPrice): array
    {
        // Look up customization data using its cart delivery address
        $context = $this->contextStateManager->getContext();
        $data = Product::getAllCustomizedDatas((int) $order->id_cart, (int) $order->id_lang, true, (int) $order->id_shop, (int) $detail['id_customization']);
        $customizations = $data[$detail['product_id']][$detail['product_attribute_id']][$context->cart->id_address_delivery] ?? [];

        // Build the customization entries displayed under the product
        $rows = [];
        foreach ($customizations as $customization) {
            $description = '';
            foreach ($customization['datas'][Product::CUSTOMIZE_TEXTFIELD] ?? [] as $field) {
                $description .= '<strong>' . $field['name'] . '</strong>: ' . $this->formatCustomizationValueForEmail($field) . '<br />';
            }

            // Include the number of images uploaded by the customer
            if (isset($customization['datas'][Product::CUSTOMIZE_FILE])) {
                $description .= $context->getTranslator()->trans('%d image(s)', [count($customization['datas'][Product::CUSTOMIZE_FILE])], 'Admin.Payment.Notification') . '<br />';
            }

            // Format the amount for the customized quantity
            $quantity = (int) $customization['quantity'];
            $rows[] = [
                'customization_text' => $description,
                'customization_quantity' => $quantity,
                'quantity' => Tools::getContextLocale($context)->formatPrice($quantity * $unitPrice, $context->currency->iso_code),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $customizationText
     */
    private function formatCustomizationValueForEmail(array $customizationText): string
    {
        static $moduleNames = [];
        static $moduleManager = null;

        // Resolve the module supplying the customization value
        if (!empty($customizationText['id_module'])) {
            $moduleId = (int) $customizationText['id_module'];

            if (!array_key_exists($moduleId, $moduleNames)) {
                $module = Module::getInstanceById($moduleId);

                if (false === $module) {
                    $moduleNames[$moduleId] = null;
                } else {
                    $moduleNames[$moduleId] = $module->name;
                }
            }

            if (!empty($moduleNames[$moduleId])) {
                if (null === $moduleManager) {
                    $moduleManager = ModuleManagerBuilder::getInstance()->build();
                }

                if ($moduleManager->isEnabled($moduleNames[$moduleId])) {
                    // Allow module-provided HTML in emails only after sanitizing to prevent XSS.
                    return Tools::purifyHTML((string) $customizationText['value']);
                }
            }
        }

        // Escape plain customer input for the email template
        return htmlspecialchars((string) $customizationText['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Render the shop's invoice collection as a PDF attachment.
     */
    private function getInvoiceAttachment(Order $order): ?array
    {
        // Check that the shop issues invoices and has numbered this order's invoice
        if (!Configuration::get('PS_INVOICE') || !$order->invoice_number) {
            return null;
        }

        // Let modules prepare invoice data before rendering the PDF
        $invoices = $order->getInvoicesCollection();
        Hook::exec('actionPDFInvoiceRender', ['order_invoice_list' => $invoices]);
        $pdf = new PDF($invoices, PDF::TEMPLATE_INVOICE, $this->contextStateManager->getContext()->smarty);

        return ['content' => $pdf->render(false), 'name' => $pdf->getFilename(), 'mime' => 'application/pdf'];
    }
}

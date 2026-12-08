<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Presenter\Order;

use Address;
use AddressFormat;
use Carrier;
use Configuration;
use Context;
use Currency;
use CustomerMessage;
use Doctrine\Common\Annotations\AnnotationException;
use Order;
use OrderDetail;
use OrderReturn;
use PrestaShop\PrestaShop\Adapter\Carrier\TrackingUrlFormatter;
use PrestaShop\PrestaShop\Adapter\ContainerFinder;
use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\AbstractLazyArray;
use PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartPresenter;
use PrestaShop\PrestaShop\Adapter\Presenter\LazyArrayAttribute;
use PrestaShop\PrestaShop\Adapter\Presenter\Object\ObjectPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Shipment\ShipmentTotalsCalculatorInterface;
use PrestaShop\PrestaShop\Core\Util\ColorBrightnessCalculator;
use PrestaShopBundle\Entity\Repository\ShipmentRepository;
use PrestaShopBundle\Entity\ShipmentProduct;
use PrestaShopBundle\Translation\TranslatorComponent;
use PrestaShopException;
use Product;
use ProductDownload;
use ReflectionException;
use TaxConfiguration;
use Tools;
use Validate;

class OrderLazyArray extends AbstractLazyArray
{
    /** @var CartPresenter */
    private $cartPresenter;

    /** @var ObjectPresenter */
    private $objectPresenter;

    /** @var PriceFormatter */
    private $priceFormatter;

    /** @var TranslatorComponent */
    private $translator;

    /** @var TaxConfiguration */
    private $taxConfiguration;

    /** @var Order */
    private $order;

    /** @var OrderSubtotalLazyArray */
    private $subTotals;

    /** @var ShipmentRepository */
    private $shipmentRepository;

    /** @var ShipmentTotalsCalculatorInterface */
    private $shipmentTotalCalculator;

    /**
     * OrderArray constructor.
     *
     * @throws AnnotationException
     * @throws ReflectionException
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
        $this->cartPresenter = new CartPresenter();
        $this->objectPresenter = new ObjectPresenter();
        $this->priceFormatter = new PriceFormatter();
        $this->translator = Context::getContext()->getTranslator();
        $this->taxConfiguration = new TaxConfiguration();
        $this->subTotals = new OrderSubtotalLazyArray($this->order);
        $containerFinder = new ContainerFinder(Context::getContext());
        $this->shipmentRepository = $containerFinder->getContainer()->get(ShipmentRepository::class);
        $this->shipmentTotalCalculator = $containerFinder->getContainer()->get(ShipmentTotalsCalculatorInterface::class);
        $this->initExtraPropertiesBag(Order::class, (int) $order->id, (int) $order->id_lang ?: null);

        parent::__construct();
    }

    /**
     * @return mixed
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getTotals()
    {
        $amounts = $this->getAmounts();

        return $amounts['totals'];
    }

    /**
     * @return int
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getIdAddressInvoice()
    {
        return $this->order->id_address_invoice;
    }

    /**
     * @return int
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getIdAddressDelivery()
    {
        return $this->order->id_address_delivery;
    }

    /**
     * @return mixed
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getSubtotals()
    {
        return $this->subTotals;
    }

    /**
     * @return int
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getProductsCount()
    {
        return count($this->getProducts());
    }

    /**
     * @return mixed
     *
     * @throws PrestaShopException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getShipping()
    {
        $details = $this->getDetails();

        return $details['shipping'];
    }

    /**
     * @return mixed
     *
     * @throws PrestaShopException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function hasShipments()
    {
        $details = $this->getDetails();

        return $details['shipments'];
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getProducts()
    {
        $order = $this->order;

        $orderProducts = $order->getProducts();
        $orderPaid = $order->getCurrentOrderState() && $order->getCurrentOrderState()->paid;

        $context = Context::getContext();
        $imageRetriever = new ImageRetriever($context->link);
        $includeTaxes = $this->includeTaxes();
        foreach ($orderProducts as &$orderProduct) {
            // Use data from OrderDetail in case that the Product has been deleted
            $orderProduct['name'] = $orderProduct['product_name'];
            $orderProduct['quantity'] = $orderProduct['product_quantity'];
            $orderProduct['id_product'] = $orderProduct['product_id'];
            $orderProduct['id_product_attribute'] = $orderProduct['product_attribute_id'];

            // The order detail keeps the purchased product ID even after the product is deleted.
            $orderProduct['attributes'] = [];
            $orderProduct['default_image'] = false;
            $orderProduct['cover'] = false;
            $orderProduct['unit_price_full'] = '';
            $product = new Product((int) $orderProduct['product_id'], false, (int) $order->id_lang, (int) $order->id_shop);
            if (Validate::isLoadedObject($product) && $product->isAssociatedToShop((int) $order->id_shop)) {
                // Load the attributes and price impacts of the purchased combination.
                $attributes = [];
                if ($orderProduct['product_attribute_id']) {
                    $attributes = $product->getAttributesGroups((int) $order->id_lang, (int) $orderProduct['product_attribute_id']);
                }
                $orderProduct['attributes'] = array_column($attributes, 'attribute_name', 'public_group_name');

                // Use the product cover and the first image assigned to the purchased combination.
                $images = $imageRetriever->getAllProductImages($orderProduct, $context->language);
                foreach ($images as $image) {
                    if ($image['cover']) {
                        $orderProduct['cover'] = $image;
                    }
                    if (!$orderProduct['default_image'] && in_array($orderProduct['product_attribute_id'], $image['associatedVariants'])) {
                        $orderProduct['default_image'] = $image;
                    }
                }

                // Fall back to the first product image when the combination has no image of its own.
                $orderProduct['default_image'] = $orderProduct['default_image'] ?: reset($images);
                $orderProduct['cover'] = $orderProduct['cover'] ?: $orderProduct['default_image'];

                // Format the price paid per measurement unit using the available catalog ratio.
                $orderProduct['unit_price_full'] = $this->getFormattedUnitPrice($orderProduct, $attributes[0] ?? null, $includeTaxes, Currency::getCurrencyInstance((int) $order->id_currency));
            }

            $productPrice = $includeTaxes ? 'product_price_wt' : 'product_price';
            $totalPrice = $includeTaxes ? 'total_wt' : 'total_price';

            $orderProduct['price'] = $this->priceFormatter->format(
                $orderProduct[$productPrice],
                Currency::getCurrencyInstance((int) $order->id_currency)
            );
            $orderProduct['total'] = $this->priceFormatter->format(
                $orderProduct[$totalPrice],
                Currency::getCurrencyInstance((int) $order->id_currency)
            );

            if ($orderPaid && $orderProduct['is_virtual']) {
                $id_product_download = ProductDownload::getIdFromIdProduct($orderProduct['product_id']);
                $product_download = new ProductDownload($id_product_download);
                if ($product_download->display_filename != '') {
                    $orderProduct['download_link'] =
                        $product_download->getTextLink($orderProduct['download_hash'])
                        . '&id_order=' . (int) $order->id
                        . '&secure_key=' . $order->secure_key;
                }
            }
        }

        // Add returned quantities and the customization fields saved at checkout.
        OrderReturn::addReturnedQuantity($orderProducts, $order->id);
        $orderProducts = $this->cartPresenter->addCustomizedDataByCartId($orderProducts, (int) $order->id_cart);

        return $this->addOrderOwnershipProofToCustomizationFileUrls($orderProducts);
    }

    /**
     * Format the price paid per measurement unit using the product and combination's catalog ratio.
     */
    private function getFormattedUnitPrice(array $product, ?array $combination, bool $includeTaxes, Currency $currency): string
    {
        // The unit and the combination's price impacts are catalog data.
        if (empty($product['unity']) || ($product['product_attribute_id'] && $combination === null)) {
            return '';
        }

        // Calculate how many measurement units correspond to one purchased item.
        $catalogPrice = (float) $product['price'] + (float) ($combination['price'] ?? 0);
        $catalogUnitPrice = (float) $product['unit_price'] + (float) ($combination['unit_price_impact'] ?? 0);
        if ($catalogPrice <= 0 || $catalogUnitPrice <= 0) {
            return '';
        }

        // Apply the ratio to the tax-inclusive or tax-exclusive purchase price.
        $paidPrice = $product[$includeTaxes ? 'unit_price_tax_incl' : 'unit_price_tax_excl'];

        return $this->priceFormatter->format($paidPrice * $catalogUnitPrice / $catalogPrice, $currency) . ' ' . $product['unity'];
    }

    /**
     * @return array{
     *     virtual_products: array<int, array<string, mixed>>,
     *     physical_products: array<int, array{
     *         carrier: array{
     *             name: string,
     *             delay: string|array<string>
     *         },
     *         products: array<int, array<string, mixed>>
     *     }>
     * }
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getOrderShipments(): array
    {
        $orderProducts = $this->getProducts();
        $shipments = $this->shipmentRepository->findByOrderId($this->order->id);
        $langId = Context::getContext()->language->id;

        $indexedOrderProducts = [];
        $virtualProducts = [];

        foreach ($orderProducts as $product) {
            if (!empty($product['is_virtual'])) {
                $virtualProducts[] = $product;
            } else {
                $indexedOrderProducts[$product['id_order_detail']] = $product;
            }
        }

        $physicalProductsByCarrier = [];

        foreach ($shipments as $shipment) {
            $carrier = new Carrier($shipment->getCarrierId());

            /** @var ShipmentProduct[] $shipmentProducts */
            $shipmentProducts = $shipment->getProducts();

            $mappedProducts = [];

            foreach ($shipmentProducts as $shipmentProduct) {
                $orderDetailId = $shipmentProduct->getOrderDetailId();

                if (isset($indexedOrderProducts[$orderDetailId])) {
                    $product = $indexedOrderProducts[$orderDetailId];
                    $product['quantity'] = $shipmentProduct->getQuantity();

                    $includeTaxes = $this->includeTaxes();
                    $total = $this->shipmentTotalCalculator->calculate($orderDetailId, $shipmentProduct->getQuantity(), $includeTaxes);

                    $product['total'] = $this->priceFormatter->format(
                        $total,
                        Currency::getCurrencyInstance((int) $this->order->id_currency)
                    );
                    $mappedProducts[] = array_merge(
                        $product,
                        [
                            'quantity_shipped' => $shipmentProduct->getQuantity(),
                            'shipment_id' => $shipment->getId(),
                        ]
                    );
                }
            }

            if (!empty($mappedProducts)) {
                $physicalProductsByCarrier[] = [
                    'carrier' => [
                        'name' => $carrier->name,
                        'delay' => $carrier->delay[$langId] ?? $carrier->delay,
                    ],
                    'products' => $mappedProducts,
                ];
            }
        }

        return [
            'virtual_products' => $virtualProducts,
            'physical_products' => $physicalProductsByCarrier,
        ];
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAmounts()
    {
        $order = $this->order;

        $amounts['subtotals'] = $this->subTotals;

        $amounts['totals'] = [];
        $amount = $this->includeTaxes() ? $order->total_paid : $order->total_paid_tax_excl;
        $amounts['totals']['total'] = [
            'type' => 'total',
            'label' => $this->translator->trans('Total', [], 'Shop.Theme.Checkout'),
            'amount' => $amount,
            'value' => $this->priceFormatter->format($amount, Currency::getCurrencyInstance((int) $order->id_currency)),
        ];

        $amounts['totals']['total_paid'] = [
            'type' => 'total_paid',
            'label' => $this->translator->trans('Total paid', [], 'Shop.Theme.Checkout'),
            'amount' => $order->total_paid_real,
            'value' => $this->priceFormatter->format(
                $order->total_paid_real,
                Currency::getCurrencyInstance((int) $order->id_currency)
            ),
        ];

        $amounts['totals']['total_including_tax'] = [
            'type' => 'total_including_tax',
            'label' => $this->translator->trans('Total (tax incl.)', [], 'Shop.Theme.Checkout'),
            'amount' => $order->total_paid_tax_incl,
            'value' => $this->priceFormatter->format(
                $order->total_paid_tax_incl,
                Currency::getCurrencyInstance((int) $order->id_currency)
            ),
        ];

        $amounts['totals']['total_excluding_tax'] = [
            'type' => 'total_excluding_tax',
            'label' => $this->translator->trans('Total (tax excl.)', [], 'Shop.Theme.Checkout'),
            'amount' => $order->total_paid_tax_excl,
            'value' => $this->priceFormatter->format(
                $order->total_paid_tax_excl,
                Currency::getCurrencyInstance((int) $order->id_currency)
            ),
        ];

        return $amounts;
    }

    /**
     * @return OrderDetailLazyArray
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getDetails()
    {
        return new OrderDetailLazyArray($this->order, $this->shipmentRepository);
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getHistory()
    {
        $order = $this->order;

        $orderHistory = [];
        $context = Context::getContext();
        $historyList = $order->getHistory($context->language->id, false, true);

        foreach ($historyList as $historyId => $history) {
            // HistoryList only contains order states that are not hidden to customers, the last visible order state,
            // that is to say the one we get in the first iteration
            if ($historyId === array_key_first($historyList)) {
                $historyId = 'current';
            }
            $orderHistory[$historyId] = $history;
            $orderHistory[$historyId]['history_date'] = Tools::displayDate($history['date_add'], true);
            $orderHistory[$historyId]['contrast'] = (new ColorBrightnessCalculator())->isBright($history['color']) ? 'dark' : 'bright';
        }

        if (!isset($orderHistory['current'])) {
            $orderHistory['current'] = $this->getDefaultHistory();
        }

        return $orderHistory;
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getMessages()
    {
        $order = $this->order;

        $messages = [];
        $customerMessages = CustomerMessage::getMessagesByOrderId((int) $order->id, false);

        foreach ($customerMessages as $cmId => $customerMessage) {
            $messages[$cmId] = $customerMessage;
            $messages[$cmId]['message_date'] = Tools::displayDate($customerMessage['date_add'], true);
            if (isset($customerMessage['elastname']) && $customerMessage['elastname']) {
                $messages[$cmId]['name'] = $customerMessage['efirstname'] . ' ' . $customerMessage['elastname'];
            } elseif ($customerMessage['clastname']) {
                $messages[$cmId]['name'] = $customerMessage['cfirstname'] . ' ' . $customerMessage['clastname'];
            } else {
                $messages[$cmId]['name'] = Configuration::get('PS_SHOP_NAME');
            }
        }

        return $messages;
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCarrier()
    {
        $order = $this->order;

        $carrier = new Carrier((int) $order->id_carrier, (int) $order->getAssociatedLanguage()->getId());
        $orderCarrier = $this->objectPresenter->present($carrier);
        $orderCarrier['name'] = ($carrier->name == '0') ? Configuration::get('PS_SHOP_NAME') : $carrier->name;
        $orderCarrier['delay'] = $carrier->delay;

        return $orderCarrier;
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAddresses()
    {
        $order = $this->order;

        $orderAddresses = [
            'delivery' => [],
            'invoice' => [],
        ];

        $addressDelivery = new Address((int) $order->id_address_delivery);
        $addressInvoice = new Address((int) $order->id_address_invoice);

        if (!$order->isVirtual()) {
            $orderAddresses['delivery'] = $this->objectPresenter->present($addressDelivery);
            $orderAddresses['delivery']['formatted'] =
                AddressFormat::generateAddress($addressDelivery, [], '<br />');
        }

        $orderAddresses['invoice'] = $this->objectPresenter->present($addressInvoice);
        $orderAddresses['invoice']['formatted'] = AddressFormat::generateAddress($addressInvoice, [], '<br />');

        return $orderAddresses;
    }

    /**
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getFollowUp()
    {
        $order = $this->order;

        $carrier = $this->getCarrier();
        if (!empty($carrier['url']) && !empty($order->getShippingNumber())) {
            return TrackingUrlFormatter::format($carrier['url'], $order->getShippingNumber(), $order);
        }

        return '';
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getLabels()
    {
        return [
            'tax_short' => ($this->includeTaxes())
                ? $this->translator->trans('(tax incl.)', [], 'Shop.Theme.Global')
                : $this->translator->trans('(tax excl.)', [], 'Shop.Theme.Global'),
            'tax_long' => ($this->includeTaxes())
                ? $this->translator->trans('(tax included)', [], 'Shop.Theme.Global')
                : $this->translator->trans('(tax excluded)', [], 'Shop.Theme.Global'),
        ];
    }

    /**
     * @return bool|mixed
     */
    private function includeTaxes()
    {
        return $this->taxConfiguration->includeTaxes();
    }

    /**
     * @return array
     */
    private function getDefaultHistory()
    {
        return [
            'id_order_state' => '',
            'invoice' => '',
            'send_email' => '',
            'module_name' => '',
            'color' => '',
            'unremovable' => '',
            'hidden' => '',
            'loggable' => '',
            'delivery' => '',
            'shipped' => '',
            'paid' => '',
            'pdf_invoice' => '',
            'pdf_delivery' => '',
            'deleted' => '',
            'id_order_history' => '',
            'id_employee' => '',
            'id_order' => '',
            'date_add' => '',
            'employee_firstname' => '',
            'employee_lastname' => '',
            'ostate_name' => '',
            'history_date' => '',
            'contrast' => '',
        ];
    }

    /**
     * Customization files are served by UploadController only to the owner of the cart they were
     * uploaded in, or to a visitor proving ownership of the order with its reference AND secure key.
     */
    private function addOrderOwnershipProofToCustomizationFileUrls(array $products): array
    {
        /**
         * @param array|string $url
         *
         * @return array|string
         */
        $addReferenceFunction = function ($imageUrl) use (&$addReferenceFunction) {
            if (is_array($imageUrl)) {
                foreach ($imageUrl as $key => $url) {
                    $imageUrl[$key] = $addReferenceFunction($url);
                }
            } else {
                // deconstruct the url and rebuild it with the order reference and secure key added
                $parsedUrl = parse_url($imageUrl);
                parse_str($parsedUrl['query'] ?? '', $parsedQuery);
                $newQuery = http_build_query(array_merge($parsedQuery, [
                    'reference' => $this->order->reference,
                    'secure_key' => $this->order->secure_key,
                ]));
                $imageUrl = http_build_url(array_merge($parsedUrl, ['query' => $newQuery]));
            }

            return $imageUrl;
        };
        foreach ($products as &$product) {
            foreach ($product['customizations'] as &$customization) {
                foreach ($customization['fields'] as &$field) {
                    if ($field['type'] === 'image') {
                        $field['image'] = $addReferenceFunction($field['image']);
                    }
                }
            }
        }

        return $products;
    }
}

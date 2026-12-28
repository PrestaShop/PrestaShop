<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Presenter\Product;

use Category;
use Combination;
use Context;
use Customization;
use DateTime;
use Db;
use Language;
use Link;
use Manufacturer;
use Pack;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\Decimal\Operation\Rounding;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\AbstractLazyArray;
use PrestaShop\PrestaShop\Adapter\Presenter\LazyArrayAttribute;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever;
use PrestaShop\PrestaShop\Core\Domain\Product\ProductCustomizabilitySettings;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\ValueObject\OutOfStockType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\DeliveryTimeNoteType;
use PrestaShop\PrestaShop\Core\Product\ProductPresentationSettings;
use Product;
use ReflectionException;
use Symfony\Component\Translation\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tools;
use Validate;

/**
 * @property string $availability_message
 * @property string|null $availability_submessage
 */
class ProductLazyArray extends AbstractLazyArray
{
    /**
     * Request-scoped cache of default-category names, keyed "<id_shop>-<id_lang>-<id_category>",
     * primed in batch by cacheCategoryNames() so a cart of N products runs one category-name query
     * instead of N (issue #14979).
     *
     * @var array<string, string>
     */
    private static $categoryNamesCache = [];

    /**
     * @var ImageRetriever
     */
    protected $imageRetriever;

    /**
     * @var Link
     */
    protected $link;

    /**
     * @var PriceFormatter
     */
    protected $priceFormatter;

    /**
     * @var ProductColorsRetriever
     */
    protected $productColorsRetriever;

    /**
     * @var TranslatorInterface
     */
    protected $translator;

    /**
     * @var ProductPresentationSettings
     */
    protected $settings;

    /**
     * @var array
     */
    protected $product;

    /**
     * @var Language
     */
    protected $language;

    /**
     * @var HookManager
     */
    protected $hookManager;

    /**
     * @var Configuration
     */
    protected $configuration;

    public function __construct(
        ProductPresentationSettings $settings,
        array $product,
        Language $language,
        ImageRetriever $imageRetriever,
        Link $link,
        PriceFormatter $priceFormatter,
        ProductColorsRetriever $productColorsRetriever,
        TranslatorInterface $translator,
        ?HookManager $hookManager = null,
        ?Configuration $configuration = null,
    ) {
        $this->settings = $settings;
        $this->product = $product;
        $this->language = $language;
        $this->imageRetriever = $imageRetriever;
        $this->link = $link;
        $this->priceFormatter = $priceFormatter;
        $this->productColorsRetriever = $productColorsRetriever;
        $this->translator = $translator;
        $this->hookManager = $hookManager ?? new HookManager();
        $this->configuration = $configuration ?? new Configuration();
        $this->initExtraPropertiesBag(
            Product::class,
            (int) ($this->product['id_product'] ?? 0),
            $language->getId()
        );

        // Load image information right away
        $this->fillImages($product, $language);

        // Load pricing information right away
        $this->addPriceInformation($settings, $product);

        // Load quantity information right away
        $this->addQuantityInformation($settings, $product, $language);

        parent::__construct();

        // Make all properties from the provided array available,
        // even if they are not implemented via a specific method.
        $this->appendArray($this->product);
    }

    /**
     * @return mixed
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getId()
    {
        return $this->product['id_product'];
    }

    /**
     * @return array|mixed
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAttributes()
    {
        if (isset($this->product['attributes'])) {
            return $this->product['attributes'];
        }

        return [];
    }

    /**
     * Returns information, if a customization is required to purchase this product.
     *
     * @return bool
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCustomizationRequired()
    {
        if (!isset($this->product['customization_required'])) {
            $this->product['customization_required'] = false;
            // If customizable property passed here was true and customization feature is enabled,
            // we can further check the fields.
            if (
                !empty($this->product['customizable'])
                && Customization::isFeatureActive()
            ) {
                //  Now, we fetch the required customization fields and if we find some, the product requires customization.
                if (
                    count(
                        Product::getRequiredCustomizableFieldsStatic(
                            (int) $this->product['id_product']
                        )
                    )
                ) {
                    // And we cache it
                    $this->product['customization_required'] = true;
                }
            }
        }

        return $this->product['customization_required'];
    }

    /**
     * @return bool
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getShowPrice()
    {
        return $this->shouldShowPrice($this->settings, $this->product);
    }

    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAllowOosp(): bool|int
    {
        if (!isset($this->product['allow_oosp'])) {
            $this->product['allow_oosp'] = Product::isAvailableWhenOutOfStock(
                (int) $this->product['out_of_stock']
            );
        }

        return $this->product['allow_oosp'];
    }

    /**
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getWeightUnit()
    {
        return $this->configuration->get('PS_WEIGHT_UNIT');
    }

    /**
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getUrl()
    {
        return $this->getProductURL($this->product, $this->language);
    }

    /**
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getLink()
    {
        return $this->getProductURL($this->product, $this->language);
    }

    /**
     * Get the short description converted to readable plain text.
     *
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getDescriptionShortText(): string
    {
        return Tools::htmlToText($this->product['description_short'] ?? '');
    }

    /**
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCanonicalUrl()
    {
        return $this->getProductURL($this->product, $this->language, true);
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAddToCartUrl()
    {
        if (
            $this->shouldEnableAddToCartButton($this->product, $this->settings)
        ) {
            return $this->link->getAddToCartURL(
                $this->product['id_product'],
                $this->product['id_product_attribute']
            );
        }

        return null;
    }

    /**
     * @return array|bool
     *
     * @throws InvalidArgumentException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCondition()
    {
        if (empty($this->product['show_condition'])) {
            return false;
        }

        switch ($this->product['condition']) {
            case 'new':
                return [
                    'type' => 'new',
                    'label' => $this->translator->trans(
                        'New',
                        [],
                        'Shop.Theme.Catalog'
                    ),
                    'schema_url' => 'https://schema.org/NewCondition',
                ];
            case 'used':
                return [
                    'type' => 'used',
                    'label' => $this->translator->trans(
                        'Used',
                        [],
                        'Shop.Theme.Catalog'
                    ),
                    'schema_url' => 'https://schema.org/UsedCondition',
                ];
            case 'refurbished':
                return [
                    'type' => 'refurbished',
                    'label' => $this->translator->trans(
                        'Refurbished',
                        [],
                        'Shop.Theme.Catalog'
                    ),
                    'schema_url' => 'https://schema.org/RefurbishedCondition',
                ];
            case 'damaged':
                return [
                    'type' => 'damaged',
                    'label' => $this->translator->trans('Damaged', [], 'Shop.Theme.Catalog'),
                    'schema_url' => 'https://schema.org/DamagedCondition',
                ];
            case 'open_box':
                return [
                    'type' => 'open_box',
                    'label' => $this->translator->trans('New, open box', [], 'Shop.Theme.Catalog'),
                    'schema_url' => 'https://schema.org/NewCondition',
                ];
            case 'new_with_defects':
                return [
                    'type' => 'new_with_defects',
                    'label' => $this->translator->trans('New, minor defects', [], 'Shop.Theme.Catalog'),
                    'schema_url' => 'https://schema.org/NewCondition',
                ];
            default:
                return false;
        }
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getDeliveryInformation()
    {
        // If the product is virtual, we don't show delivery information
        if ($this->getVirtual()) {
            return null;
        }

        // If the product cannot be ordered, we don't show delivery information
        if (!$this->shouldEnableAddToCartButton($this->product, $this->settings)) {
            return null;
        }

        // Get proper quantity available value
        $productQuantity = $this->product['stock_quantity'] ?? $this->product['quantity'];

        // Type 0 - no delivery information
        if ($this->product['additional_delivery_times'] == DeliveryTimeNoteType::TYPE_NONE) {
            return null;

        // Type 1 - use default information
        } elseif ($this->product['additional_delivery_times'] == DeliveryTimeNoteType::TYPE_DEFAULT) {
            if ($productQuantity >= $this->getQuantityWanted()) {
                return $this->configuration->get('PS_LABEL_DELIVERY_TIME_AVAILABLE')[$this->language->id] ?? null;
            } else {
                return $this->configuration->get('PS_LABEL_DELIVERY_TIME_OOSBOA')[$this->language->id] ?? null;
            }

        // Type 2 - use product information
        } elseif ($this->product['additional_delivery_times'] == DeliveryTimeNoteType::TYPE_SPECIFIC) {
            if ($productQuantity >= $this->getQuantityWanted()) {
                return $this->product['delivery_in_stock'] ?? null;
            } else {
                return $this->product['delivery_out_stock'] ?? null;
            }
        }

        return null;
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getEmbeddedAttributes()
    {
        $whitelist = $this->getProductAttributeWhitelist();
        $embeddedProductAttributes = [];

        foreach ($this->product as $attribute => $value) {
            if (in_array($attribute, $whitelist)) {
                $embeddedProductAttributes[$attribute] = $value;
            }
        }

        // allow_oosp can now be computed lazily, so make sure it is exposed
        // in embedded attributes even when it was not precomputed beforehand.
        if (in_array('allow_oosp', $whitelist)) {
            $embeddedProductAttributes['allow_oosp'] = $this->getAllowOosp();
        }

        return $embeddedProductAttributes;
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getFileSizeFormatted()
    {
        if (!isset($this->product['attachments'])) {
            return null;
        }
        foreach ($this->product['attachments'] as $attachment) {
            return Tools::formatBytes($attachment['file_size'], 2);
        }

        return null;
    }

    /**
     * @return array
     *
     * @throws ReflectionException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAttachments()
    {
        // If this is a first call to this property
        if (!isset($this->product['attachments'])) {
            $this->product['attachments'] = [];

            /*
             * There is an optional cache_has_attachments property, which if passed, informs us if the product
             * has attachments or not in a fast way. We will load attachments only if this property was not passed
             * or is true.
             *
             * This property which needs to be managed every time a file is changed.
             * It can sometimes lead to database inconsistency.
             */
            if (
                !isset($this->product['cache_has_attachments'])
                || $this->product['cache_has_attachments']
            ) {
                $this->product['attachments'] = Product::getAttachmentsStatic(
                    (int) $this->language->id,
                    $this->product['id_product']
                );

                // Add file sizes to every attachment
                foreach ($this->product['attachments'] as &$attachment) {
                    if (!isset($attachment['file_size_formatted'])) {
                        $attachment['file_size_formatted'] = Tools::formatBytes(
                            $attachment['file_size'],
                            2
                        );
                    }
                }
            }
        }

        return $this->product['attachments'];
    }

    /**
     * @return array|mixed
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getQuantityDiscounts()
    {
        return isset($this->product['quantity_discounts'])
            ? $this->product['quantity_discounts']
            : [];
    }

    /**
     * @return mixed|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getReferenceToDisplay()
    {
        $combinationData = $this->getCombinationSpecificData();
        if (!empty($combinationData['reference'])) {
            return $combinationData['reference'];
        }

        if (!empty($this->product['reference'])) {
            return $this->product['reference'];
        }

        return null;
    }

    /**
     * Returns all product features, not grouped yet for performance reasons.
     *
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getFeatures()
    {
        /*
         * If features were not loaded yet, we will ask for them if needed - usually on product page.
         * However, if really hunting performance and you know you will need features in listing for bunch of products,
         * fetch them with one query (in more performant way) and pass them here when constructing this object.
         */
        if (!isset($this->product['features'])) {
            $this->product['features'] = Product::getFrontFeaturesStatic(
                (int) $this->language->id,
                $this->product['id_product'],
                (int) ($this->product['id_product_attribute'] ?? 0)
            );
        }

        return $this->product['features'];
    }

    /**
     * Returns all product feature values nicely grouped by feature name.
     *
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getGroupedFeatures()
    {
        return $this->buildGroupedFeatures($this->getFeatures());
    }

    /**
     * See following resources for up-to-date information
     * https://support.google.com/merchants/answer/6324448
     * https://schema.org/ItemAvailability
     *
     * @return string
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getSeoAvailability()
    {
        // Availability for displaying discontinued products, if enabled
        if ($this->product['active'] != 1) {
            return 'https://schema.org/Discontinued';
        // If product is in stock or stock management is disabled (= we have everything in stock)
        } elseif (
            $this->product['quantity'] > 0
            || !$this->configuration->get('PS_STOCK_MANAGEMENT')
        ) {
            return 'https://schema.org/InStock';
        // If it's not in stock, but available for order
        } elseif (
            $this->product['quantity'] <= 0
            && $this->getAllowOosp()
        ) {
            return 'https://schema.org/BackOrder';
        // If it's not in stock and not available for order
        } else {
            return 'https://schema.org/OutOfStock';
        }
    }

    /**
     * @return array
     *
     * @throws InvalidArgumentException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getLabels()
    {
        return [
            'tax_short' => $this->settings->include_taxes
                ? $this->translator->trans(
                    '(tax incl.)',
                    [],
                    'Shop.Theme.Global'
                )
                : $this->translator->trans(
                    '(tax excl.)',
                    [],
                    'Shop.Theme.Global'
                ),
            'tax_long' => $this->settings->include_taxes
                ? $this->translator->trans(
                    'Tax included',
                    [],
                    'Shop.Theme.Global'
                )
                : $this->translator->trans(
                    'Tax excluded',
                    [],
                    'Shop.Theme.Global'
                ),
        ];
    }

    /**
     * @return array|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getEcotax()
    {
        if (isset($this->product['ecotax'])) {
            return [
                'value' => $this->priceFormatter->format(
                    $this->product['ecotax']
                ),
                'amount' => $this->product['ecotax'],
                'rate' => $this->product['ecotax_rate'],
            ];
        }

        return null;
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getManufacturerName()
    {
        if (!isset($this->product['manufacturer_name'])) {
            // Assign empty value
            $this->product['manufacturer_name'] = null;

            // If we have manufacturer ID, we will try to load it's name and assign it
            if (!empty($this->product['id_manufacturer'])) {
                $manufacturerName = Manufacturer::getNameById(
                    (int) $this->product['id_manufacturer']
                );
                if (!empty($manufacturerName)) {
                    $this->product['manufacturer_name'] = $manufacturerName;
                }
            }
        }

        return $this->product['manufacturer_name'];
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCategory()
    {
        if (!isset($this->product['category'])) {
            $categoryLinkRewrite = Category::getLinkRewrite(
                (int) $this->product['id_category_default'],
                (int) $this->language->id
            );
            $this->product['category'] = !empty($categoryLinkRewrite)
                ? $categoryLinkRewrite
                : null;
        }

        return $this->product['category'];
    }

    /**
     * @return string|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCategoryName()
    {
        if (!isset($this->product['category_name'])) {
            $idShop = (int) Context::getContext()->shop->id;
            $idLang = (int) $this->language->id;
            $idCategory = (int) $this->product['id_category_default'];
            $cacheKey = $idShop . '-' . $idLang . '-' . $idCategory;

            // Served from the batch primed by CartLazyArray::getProducts() when available (issue
            // #14979); otherwise the original single-row query, so the value is unchanged either way.
            if (array_key_exists($cacheKey, self::$categoryNamesCache)) {
                $categoryName = self::$categoryNamesCache[$cacheKey];
            } else {
                $categoryName = (string) Db::getInstance()->getValue(
                    'SELECT name FROM ' .
                        _DB_PREFIX_ .
                        'category_lang
                    WHERE id_shop = ' .
                        $idShop .
                        ' AND id_lang = ' .
                        $idLang .
                        ' AND id_category = ' .
                        $idCategory
                );
            }
            $this->product['category_name'] = !empty($categoryName)
                ? $categoryName
                : null;
        }

        return $this->product['category_name'];
    }

    /**
     * Primes self::$categoryNamesCache for a set of default categories in a single query, so the
     * per-product getCategoryName() lookups above are served from memory (issue #14979). The cached
     * value is exactly what the per-product `(string) getValue()` would return (missing rows memoize
     * to '' which getCategoryName() then maps to null), so the result stays byte-identical.
     *
     * @param int[] $idCategories default category ids
     * @param int $idLang
     * @param int $idShop
     */
    public static function cacheCategoryNames(array $idCategories, $idLang, $idShop)
    {
        $idLang = (int) $idLang;
        $idShop = (int) $idShop;

        $missing = [];
        foreach (array_unique(array_map('intval', $idCategories)) as $idCategory) {
            if (!array_key_exists($idShop . '-' . $idLang . '-' . $idCategory, self::$categoryNamesCache)) {
                $missing[] = $idCategory;
            }
        }
        if (empty($missing)) {
            return;
        }
        // Pre-seed '' so categories with no matching lang row stay cached and map to null identically.
        foreach ($missing as $idCategory) {
            self::$categoryNamesCache[$idShop . '-' . $idLang . '-' . $idCategory] = '';
        }

        $rows = Db::getInstance()->executeS(
            'SELECT id_category, name FROM ' . _DB_PREFIX_ . 'category_lang
            WHERE id_shop = ' . $idShop . ' AND id_lang = ' . $idLang . '
            AND id_category IN (' . implode(',', $missing) . ')'
        );
        if (is_array($rows)) {
            foreach ($rows as $row) {
                self::$categoryNamesCache[$idShop . '-' . $idLang . '-' . (int) $row['id_category']] = (string) $row['name'];
            }
        }
    }

    /**
     * @return bool
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getVirtual()
    {
        return !empty(
            $this->product['is_virtual'] || !empty($this->product['virtual'])
        );
    }

    /**
     * @return int
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getNew()
    {
        if (!isset($this->product['new'])) {
            $this->product['new'] = (int) Product::isNewStatic(
                $this->product['id_product']
            );
        }

        return $this->product['new'];
    }

    /**
     * @return array
     *
     * @throws InvalidArgumentException
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getFlags()
    {
        $flags = [];

        $show_price = $this->shouldShowPrice($this->settings, $this->product);

        if ($show_price && $this->product['online_only']) {
            $flags['online-only'] = [
                'type' => 'online-only',
                'label' => $this->translator->trans(
                    'Online only',
                    [],
                    'Shop.Theme.Catalog'
                ),
            ];
        }

        if (
            $show_price
            && $this->product['on_sale']
            && !$this->settings->catalog_mode
        ) {
            $flags['on-sale'] = [
                'type' => 'on-sale',
                'label' => $this->translator->trans(
                    'On sale!',
                    [],
                    'Shop.Theme.Catalog'
                ),
            ];
        }

        if ($show_price && $this->product['reduction']) {
            if ($this->product['discount_type'] === 'percentage') {
                $flags['discount'] = [
                    'type' => 'discount',
                    'label' => $this->product['discount_percentage'],
                ];
            } elseif ($this->product['discount_type'] === 'amount') {
                $flags['discount'] = [
                    'type' => 'discount',
                    'label' => $this->product['discount_amount_to_display'],
                ];
            } else {
                $flags['discount'] = [
                    'type' => 'discount',
                    'label' => $this->translator->trans(
                        'Reduced price',
                        [],
                        'Shop.Theme.Catalog'
                    ),
                ];
            }
        }

        if ($this->getNew()) {
            $flags['new'] = [
                'type' => 'new',
                'label' => $this->translator->trans(
                    'New',
                    [],
                    'Shop.Theme.Global'
                ),
            ];
        }

        if ($this->product['pack']) {
            $flags['pack'] = [
                'type' => 'pack',
                'label' => $this->translator->trans(
                    'Pack',
                    [],
                    'Shop.Theme.Catalog'
                ),
            ];
        }

        if ($this->shouldShowOutOfStockLabel($this->settings, $this->product)) {
            // For the label, we will follow the same logic as for normal stock label,
            // we will try combination label, then product label, then the general label.
            $combinationData = $this->getCombinationSpecificData();
            if (!empty($combinationData['available_later'])) {
                $message = $combinationData['available_later'];
            } elseif (!empty($this->product['available_later'])) {
                $message = $this->product['available_later'];
            } else {
                $config = $this->configuration->get(
                    'PS_LABEL_OOS_PRODUCTS_BOD'
                );
                $message = $config[$this->language->getId()] ?? null;
            }

            $flags['out_of_stock'] = [
                'type' => 'out_of_stock',
                'label' => $message,
            ];
        }

        $this->hookManager->exec('actionProductFlagsModifier', [
            'flags' => &$flags,
            'product' => $this->product,
        ]);

        return $flags;
    }

    /**
     * @return array
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getMainVariants()
    {
        $colors = $this->productColorsRetriever->getColoredVariants(
            $this->product['id_product']
        );

        if (!is_array($colors)) {
            return [];
        }

        return array_map(function (array $color) {
            $color['add_to_cart_url'] = $this->link->getAddToCartURL(
                $color['id_product'],
                $color['id_product_attribute']
            );
            $color['url'] = $this->getProductURL($color, $this->language);
            $color['type'] = 'color';
            $color['html_color_code'] = $color['color'];
            unset($color['color']);

            return $color;
        }, $colors);
    }

    /**
     * Returns combination specific data, if assigned. This function should be rewritten because it
     * loads the data from the first attribute found. See ProductController for more info.
     *
     * Also, on product page, $this->product['attributes'] contains a list of combinations, while in cart
     * it contains only attribute pairs like Color-Black etc.
     *
     * @return array|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getCombinationSpecificData()
    {
        if (
            !isset($this->product['attributes'])
            || !is_array($this->product['attributes'])
            || empty($this->product['attributes'])
        ) {
            return null;
        }

        return reset($this->product['attributes']);
    }

    /**
     * This function returns current combination references, if set.
     * Otherwise, it returns the base product references.
     *
     * @return array|null
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getSpecificReferences()
    {
        $specificReferences = null;

        // Get data of this combination, it contains other stuff, we will extract only what we need
        $combinationData = $this->getCombinationSpecificData();

        // Keys we want to extract from the combination data
        $referenceTypes = ['isbn', 'upc', 'ean13', 'mpn'];

        foreach ($referenceTypes as $type) {
            // First, we try to get the references of combination.
            if (!empty($combinationData[$type])) {
                $specificReference = $combinationData[$type];
            // Otherwise, we check if something is set on the product itself
            } elseif (!empty($this->product[$type])) {
                $specificReference = $this->product[$type];
            } else {
                continue;
            }

            // Get a nice readable label for this reference and save it
            $specificReferences[
                $this->getTranslatedKey($type)
            ] = $specificReference;
        }

        return $specificReferences;
    }

    /**
     * Prices should be shown for products with active "Show price" option
     * and customer groups with active "Show price" option.
     *
     * @param ProductPresentationSettings $settings
     * @param array $product
     *
     * @return bool
     */
    protected function shouldShowPrice(
        ProductPresentationSettings $settings,
        array $product,
    ): bool {
        return $settings->shouldShowPrice() && (bool) $product['show_price'];
    }

    /**
     * @param array $product
     *
     * @return bool
     */
    protected function shouldShowOutOfStockLabel(
        ProductPresentationSettings $settings,
        array $product,
    ): bool {
        if (!$settings->showLabelOOSListingPages) {
            return false;
        }

        if (!$this->configuration->getBoolean('PS_STOCK_MANAGEMENT')) {
            return false;
        }

        // Displayed only if the order of out of stock product is denied.
        if (
            $product['out_of_stock'] ==
                OutOfStockType::OUT_OF_STOCK_AVAILABLE
            || ($product['out_of_stock'] == OutOfStockType::OUT_OF_STOCK_DEFAULT
                && $this->configuration->getBoolean('PS_ORDER_OUT_OF_STOCK'))
        ) {
            return false;
        }

        return ($product['quantity_all_versions'] ?? 0) <= 0 && $product['quantity'] <= 0;
    }

    /**
     * @param array $product
     * @param Language $language
     */
    protected function fillImages(array $product, Language $language): void
    {
        // Get all product images assigned to this product.
        $productImages = $this->imageRetriever->getAllProductImages(
            $product,
            $language
        );

        // Get filtered product images matching the specified id_product_attribute
        $this->product['images'] = $this->filterImagesForCombination(
            $productImages,
            $product['id_product_attribute']
        );

        /*
         * Get default image for the current product/combination.
         * This image is usually used on places where we 100% need to show the image of the combination (cart, order confirmation).
         * It's always the first image associated to that product/combination.
         */
        $this->product['default_image'] = reset($this->product['images']);

        /*
         * Now let's define product's cover - the image used in listings.
         *
         * For products without combinations, it's simple. It's always the cover.
         *
         * For products with combinations, we can configure it. Two options:
         * 1) Always use the cover, even if it's not assigned to the combination (for example some general image with color palette).
         * 2) Use first image assigned to the combination passed to the presenter.
         * This setting is controlled by PS_USE_COMBINATION_IMAGE_IN_LISTING property.
         */
        if (
            empty($product['id_product_attribute'])
            || !$this->configuration->get('PS_USE_COMBINATION_IMAGE_IN_LISTING')
        ) {
            foreach ($productImages as $image) {
                if (isset($image['cover'])) {
                    $this->product['cover'] = $image;

                    break;
                }
            }
        }

        // In other cases or if cover was not found, we use the first image
        if (!isset($this->product['cover'])) {
            $this->product['cover'] = $this->product['default_image'];
        }
    }

    /**
     * @param array $images
     * @param int $productAttributeId
     *
     * @return array
     */
    protected function filterImagesForCombination(
        array $images,
        int $productAttributeId,
    ) {
        $filteredImages = [];

        foreach ($images as $image) {
            if (in_array($productAttributeId, $image['associatedVariants'])) {
                $filteredImages[] = $image;
            }
        }

        return 0 === count($filteredImages) ? $images : $filteredImages;
    }

    /**
     * Method that prepares all pricing information to use. Most prices are provided in the default tax configuration,
     * but also in tax-excluded and tax-included formats, making them easy to display as needed. B2B shops usually
     * present most of the prices in tax-excluded format primarily.
     *
     * @param ProductPresentationSettings $settings
     * @param array $product
     */
    protected function addPriceInformation(
        ProductPresentationSettings $settings,
        array $product,
    ): void {
        // First, we resolve the discounts to display on the product.
        $this->product['has_discount'] = false;
        $this->product['discount_type'] = null;
        $this->product['discount_percentage'] = null;
        $this->product['discount_percentage_absolute'] = null;
        $this->product['discount_amount'] = null;
        $this->product['discount_amount_to_display'] = null;
        $this->product['discount_amount_tax_excluded'] = null;
        $this->product['discount_amount_tax_included'] = null;
        $this->product['discount_amount_to_display_tax_excluded'] = null;
        $this->product['discount_amount_to_display_tax_included'] = null;

        if ($this->product['specific_prices']) {
            $this->product['has_discount'] = 0 != $this->product['reduction'];
            $this->product['discount_type'] = $this->product['specific_prices']['reduction_type'];

            /*
             * First, the percentage reduction. We fill it out only if the reduction type is percentage,
             * otherwise, we have no data and the numbers contain meaningless zeros.
             */
            if ($this->product['specific_prices']['reduction_type'] == 'percentage') {
                $absoluteReduction = new DecimalNumber($this->product['specific_prices']['reduction']);
                $absoluteReduction = $absoluteReduction->times(new DecimalNumber('100'));
                $negativeReduction = $absoluteReduction->toNegative();
                $presAbsoluteReduction = $absoluteReduction->round(2, Rounding::ROUND_HALF_UP);
                $presNegativeReduction = $negativeReduction->round(2, Rounding::ROUND_HALF_UP);

                // TODO: add percent sign according to locale preferences
                $this->product['discount_percentage'] = Context::getContext()->getCurrentLocale()->formatNumber($presNegativeReduction) . '%';
                $this->product['discount_percentage_absolute'] = Context::getContext()->getCurrentLocale()->formatNumber($presAbsoluteReduction) . '%';
            }

            /*
             * Then, the amount reduction. Amount reduction is valid for both percentage and amount reduction types,
             * because in case of percentage, we also want to display the real amount of discount. Core provides us
             * with the calculated reduction.
             *
             * Note that we must calculate the real amount of discount - see @https://github.com/PrestaShop/PrestaShop/issues/32924.
             */
            $this->product['reduction_tax_excluded'] = $this->product['price_without_reduction_without_tax'] - $this->product['price_tax_exc'];
            $this->product['reduction_tax_included'] = $this->product['price_without_reduction'] - $this->product['price'];
            $this->product['discount_amount_tax_excluded'] = $this->priceFormatter->format($this->product['price_without_reduction_without_tax'] - $this->product['price_tax_exc']);
            $this->product['discount_amount_tax_included'] = $this->priceFormatter->format($this->product['price_without_reduction'] - $this->product['price']);
            $this->product['discount_amount_to_display_tax_excluded'] = '-' . $this->product['discount_amount_tax_excluded'];
            $this->product['discount_amount_to_display_tax_included'] = '-' . $this->product['discount_amount_tax_included'];
            if ($settings->include_taxes) {
                $this->product['reduction'] = $this->product['reduction_tax_included'];
                $this->product['discount_amount'] = $this->product['discount_amount_tax_included'];
                $this->product['discount_amount_to_display'] = $this->product['discount_amount_to_display_tax_included'];
            } else {
                $this->product['reduction'] = $this->product['reduction_tax_excluded'];
                $this->product['discount_amount'] = $this->product['discount_amount_tax_excluded'];
                $this->product['discount_amount_to_display'] = $this->product['discount_amount_to_display_tax_excluded'];
            }
        }

        /*
         * Now, selling prices. We have the current selling price and the price before discounts. First, the values for the current
         * tax display context, then, the tax-included and tax-excluded values for both prices, so it's easy to display them as needed.
         */
        $this->product['price_amount_tax_excluded'] = $this->product['price_tax_exc'];
        $this->product['price_amount_tax_included'] = $this->product['price'];
        $this->product['price_tax_excluded'] = $this->priceFormatter->format($this->product['price_tax_exc']);
        $this->product['price_tax_included'] = $this->priceFormatter->format($this->product['price']);
        $this->product['regular_price_amount_tax_excluded'] = $this->product['price_without_reduction_without_tax'];
        $this->product['regular_price_amount_tax_included'] = $this->product['price_without_reduction'];
        $this->product['regular_price_tax_excluded'] = $this->priceFormatter->format($this->product['price_without_reduction_without_tax']);
        $this->product['regular_price_tax_included'] = $this->priceFormatter->format($this->product['price_without_reduction']);
        if ($settings->include_taxes) {
            $this->product['price_amount'] = $this->product['price_amount_tax_included'];
            $this->product['price'] = $this->product['price_tax_included'];
            $this->product['regular_price_amount'] = $this->product['regular_price_amount_tax_included'];
            $this->product['regular_price'] = $this->product['regular_price_tax_included'];
        } else {
            $this->product['price_amount'] = $this->product['price_amount_tax_excluded'];
            $this->product['price'] = $this->product['price_tax_excluded'];
            $this->product['regular_price_amount'] = $this->product['regular_price_amount_tax_excluded'];
            $this->product['regular_price'] = $this->product['regular_price_tax_excluded'];
        }

        /*
         * Some old weird safety check that prevents displaying discount higher than the price itself.
         * In that case, we just display the regular price as discount, without percentage or amount,
         * because they don't make sense in this case.
         */
        if ($this->product['reduction'] < $this->product['price_without_reduction']) {
            $this->product['discount_to_display'] = $this->product['discount_amount'];
            $this->product['discount_to_display_tax_excluded'] = $this->product['discount_amount_tax_excluded'];
            $this->product['discount_to_display_tax_included'] = $this->product['discount_amount_tax_included'];
        } else {
            $this->product['discount_to_display'] = $this->product['regular_price'];
            $this->product['discount_to_display_tax_excluded'] = $this->product['regular_price_tax_excluded'];
            $this->product['discount_to_display_tax_included'] = $this->product['regular_price_tax_included'];
        }

        /*
         * Now, let's format unit price display.
         *
         * If we have a unit ("per 100 g") to display after the unit price AND we have the value, we can proceed with formatting.
         * We are intentionally not using empty here, because unit price can be also zero.
         *
         * If not, we will pass empty strings.
         */
        if (
            !empty($this->product['unity'])
            && isset(
                $this->product['unit_price_tax_excluded'],
                $this->product['unit_price_tax_included']
            )
        ) {
            /*
             * We use the tax included or tax excluded price, depending on presentation settings.
             * We have the prices calculated from the Product::computeUnitPriceRatio, that is called before it gets passed here.
             *
             * The prices are already adapted to account for specific prices and combinations.
             */
            $this->product['unit_price'] = $this->priceFormatter->format(
                $settings->include_taxes
                    ? $this->product['unit_price_tax_included']
                    : $this->product['unit_price_tax_excluded']
            );

            // And add the full version with the unit after the price
            $this->product['unit_price_full'] = $this->product['unit_price'] . ' ' . $product['unity'];
        } else {
            $this->product['unit_price'] = '';
            $this->product['unit_price_full'] = '';
        }

        // Assign no-pack prices in case of products that are packs
        if ($this->product['pack']) {
            $rawNoPackPrice = Pack::noPackPrice(
                (int) $this->product['id_product']
            );
            $this->product['nopackprice'] = $rawNoPackPrice;
            $this->product[
                'nopackprice_to_display'
            ] = $this->priceFormatter->format($rawNoPackPrice);
        } else {
            $this->product['nopackprice'] = null;
            $this->product['nopackprice_to_display'] = null;
        }
    }

    /**
     * @return float
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getRoundedDisplayPrice()
    {
        return Tools::ps_round(
            $this->product['price_amount'],
            Context::getContext()->currency->precision
        );
    }

    /**
     * @param array $product
     * @param ProductPresentationSettings $settings
     *
     * @return bool
     */
    protected function shouldEnableAddToCartButton(
        array $product,
        ProductPresentationSettings $settings,
    ) {
        // If the product is disabled, we disable add to cart button
        if ($product['active'] != 1) {
            return false;
        }

        // Disable because of catalog mode enabled in Prestashop settings
        if ($this->settings->catalog_mode) {
            return false;
        }

        // Disable because of "Available for order" checkbox unchecked in product settings
        if ((bool) $product['available_for_order'] === false) {
            return false;
        }

        if (!$this->shouldShowPrice($settings, $product)) {
            return false;
        }

        if (
            $product['customizable'] ==
                ProductCustomizabilitySettings::REQUIRES_CUSTOMIZATION
            || $this->getCustomizationRequired()
        ) {
            $shouldEnable = false;

            if (isset($product['customizations'])) {
                $shouldEnable = true;
                foreach ($product['customizations']['fields'] as $field) {
                    if ($field['required'] && !$field['is_customized']) {
                        $shouldEnable = false;
                    }
                }
            }
        } else {
            $shouldEnable = true;
        }

        // Disable because of stock management
        if ($settings->stock_management_enabled && !$this->getAllowOosp()
            && ($product['quantity'] <= 0 || $product['quantity'] - $this->getQuantityWanted() < 0)
        ) {
            $shouldEnable = false;
        }

        return $shouldEnable;
    }

    /**
     * Gets the quantity wanted by the customer for the product. We will take his request,
     * but we will adjust it if it's lower than the required quantity.
     *
     * @return int Quantity of product requested by the customer, altered if needed, always a positive integer
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getQuantityWanted()
    {
        if (empty($this->product['quantity_wanted'])) {
            // Get the quantity wanted from the request
            $quantityWantedByTheCustomer = (int) Tools::getValue('quantity_wanted', 1);

            // Get minimal required quantity for purchase
            $requiredQuantityForPurchase = $this->getQuantityRequired();

            if ($quantityWantedByTheCustomer < $requiredQuantityForPurchase) {
                $quantityWantedByTheCustomer = $requiredQuantityForPurchase;
            }

            $this->product['quantity_wanted'] = $quantityWantedByTheCustomer;
        }

        return $this->product['quantity_wanted'];
    }

    /**
     * Gets the minimal quantity the customer has to purchase. We cannot just let him buy 1 piece
     * if the minimal quantity is higher. Also, we adjust it by the quantity already in cart.
     *
     * @return int Minimal quantity of product the customer buy right now, always a positive integer
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getQuantityRequired()
    {
        // For the required quantity, we will need to limit it by the minimal quantity on the low side.
        $requiredQuantityForPurchase = $this->getMinimalQuantity();

        /*
         * We reduce it by the quantity we already have in cart. If the user already has a sufficient
         * quantity in the cart, we don't need to add more. Although it may seem that we can just reset
         * the minimal quantity to one in that case, we must not do that, because the quantity in the cart
         * may not be the correct one.
         */
        if (!empty($this->product['cart_quantity'])) {
            $requiredQuantityForPurchase -= $this->product['cart_quantity'];
            if ($requiredQuantityForPurchase < 1) {
                $requiredQuantityForPurchase = 1;
            }
        }

        return $requiredQuantityForPurchase;
    }

    /**
     * Gets the minimal quantity allowed for the product or its combination. With no adjustments
     * by the current context. The builder of this object is responsible for passing the correct
     * minimal quantity depending on the combination selected.
     *
     * @return int Minimal quantity of product from it's settings, always a positive integer
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getMinimalQuantity()
    {
        $minimalQuantity = (int) $this->product['minimal_quantity'];

        // If we received faulty data, we correct it to 1
        if ($minimalQuantity < 1) {
            $minimalQuantity = 1;
        }

        return $minimalQuantity;
    }

    /**
     * {@inheritdoc}
     *
     * @param array $product
     * @param Language $language
     * @param bool $canonical
     *
     * @return string
     */
    protected function getProductURL(
        array $product,
        Language $language,
        $canonical = false,
    ) {
        $linkRewrite = isset($product['link_rewrite'])
            ? $product['link_rewrite']
            : null;
        $category = $this->getCategory();
        $ean13 = isset($product['ean13']) ? $product['ean13'] : null;

        return $this->link->getProductLink(
            $product['id_product'],
            $linkRewrite,
            $category,
            $ean13,
            $language->id,
            null,
            !$canonical && $product['id_product_attribute'] > 0
                ? $product['id_product_attribute']
                : null,
            false,
            false,
            true
        );
    }

    /**
     * @param ProductPresentationSettings $settings
     * @param array $product
     * @param Language $language
     */
    public function addQuantityInformation(
        ProductPresentationSettings $settings,
        array $product,
        Language $language,
    ) {
        $show_price = $this->shouldShowPrice($settings, $product);
        $show_availability = $show_price && $settings->stock_management_enabled;
        $this->product['show_availability'] = $show_availability;

        // Validate and format availability date
        $product['available_date'] = $this->prepareAvailabilityDate($product);

        // Default data
        $this->product['availability_message'] = null;
        $this->product['availability_submessage'] = null;
        $this->product['availability_date'] = null;
        $this->product['availability'] = null;

        // If we don't want to show availability, we return immediately
        if (!$show_availability) {
            return;
        }

        // If the product is disabled, but still displayed, we display a proper message
        if ($this->product['active'] != 1) {
            $this->product['availability_message'] = $this->translator->trans(
                'This product is no longer available for sale.',
                [],
                'Shop.Notifications.Error'
            );
            $this->product['availability'] = 'discontinued';

            return;
        }

        /*
         * To define availabiity, we will subtract the stock quantity by the quantity the customer
         * wants to add to cart. Since this class can be instantiated from multiple places, we need
         * to make sure we use proper quantity key. Normally, it's 'quantity', but on cart page,
         * it's 'stock_quantity'.
         */
        $stockQuantity = isset($product['stock_quantity']) ? $product['stock_quantity'] : $product['quantity'];
        $availableQuantity = $stockQuantity - $this->getQuantityWanted();

        // Combination labels
        $combinationData = $this->getCombinationSpecificData();

        // Now, let's generate a nice availability information. We will have 4 cases to go through.
        // Case 1 - Product in stock
        if ($availableQuantity >= 0) {
            // If the products are the last items remaining, we show different message and exclamation mark
            if ($availableQuantity < $settings->lastRemainingItems) {
                $this->product['availability'] = 'last_remaining_items';
                $this->product[
                    'availability_message'
                ] = $this->translator->trans(
                    'Last items in stock',
                    [],
                    'Shop.Theme.Catalog'
                );
            } else {
                $this->product['availability'] = 'in_stock';

                // We will primarily use label from combination if set, then label on product, then the default label from PS settings
                if (!empty($combinationData['available_now'])) {
                    $this->product['availability_message'] =
                        $combinationData['available_now'];
                } elseif (!empty($product['available_now'])) {
                    $this->product['availability_message'] =
                        $product['available_now'];
                } else {
                    $config = $this->configuration->get(
                        'PS_LABEL_IN_STOCK_PRODUCTS'
                    );
                    $this->product['availability_message'] =
                        $config[$language->id] ?? null;
                }
            }

        // Case 2 - Product not in stock, available for order
        } elseif ($this->getAllowOosp()) {
            $this->product['availability_date'] = $product['available_date'];
            $this->product['availability'] = 'available';

            // We will primarily use label from combination if set, then label on product, then the default label from PS settings
            if (!empty($combinationData['available_later'])) {
                $this->product['availability_message'] =
                    $combinationData['available_later'];
            } elseif (!empty($product['available_later'])) {
                $this->product['availability_message'] =
                    $product['available_later'];
            } else {
                $config = $this->configuration->get(
                    'PS_LABEL_OOS_PRODUCTS_BOA'
                );
                $this->product['availability_message'] =
                    $config[$language->id] ?? null;
            }

        // Case 3 - OOSP disabled and customer wants to add more items to cart than are in stock
        } elseif ($product['quantity'] > 0) {
            $this->product['availability_date'] = $product['available_date'];
            $this->product['availability'] = 'unavailable';

            $this->product['availability_message'] = $this->translator->trans(
                'There are not enough products in stock',
                [],
                'Shop.Notifications.Error'
            );

        // Case 4 - Product not in stock, not available for order
        } else {
            $this->product['availability_date'] = $product['available_date'];
            $this->product['availability'] = 'unavailable';

            // We will primarily use label from combination if set, then label on product, then the default label from PS settings
            if (!empty($combinationData['available_later'])) {
                $this->product['availability_message'] =
                    $combinationData['available_later'];
            } elseif (!empty($product['available_later'])) {
                $this->product['availability_message'] =
                    $product['available_later'];
            } else {
                $config = $this->configuration->get(
                    'PS_LABEL_OOS_PRODUCTS_BOD'
                );
                $this->product['availability_message'] =
                    $config[$language->id] ?? null;
            }

            // If the product has combinations and other combination is in stock, we show a small hint about it
            if (
                $product['cache_default_attribute']
                && $product['quantity_all_versions'] > 0
            ) {
                $this->product[
                    'availability_submessage'
                ] = $this->translator->trans(
                    'Other product variations available',
                    [],
                    'Shop.Theme.Catalog'
                );
            }
        }
    }

    /**
     * Returns extra price associated with current combination, if provided
     *
     * @return float
     */
    #[LazyArrayAttribute(arrayAccess: true)]
    public function getAttributePrice()
    {
        if (!isset($this->product['attribute_price'])) {
            if (!empty($this->product['id_product_attribute'])) {
                $this->product[
                    'attribute_price'
                ] = (float) Combination::getPrice(
                    $this->product['id_product_attribute']
                );
            } else {
                $this->product['attribute_price'] = 0;
            }
        }

        return (float) $this->product['attribute_price'];
    }

    /**
     * Validates and formats available_date property passed into the lazy array.
     * It will return the date back only if it's a valid date in the future.
     * Also handles the case when the date was not passed at all.
     *
     * @param array $product
     *
     * @return string|null
     */
    protected function prepareAvailabilityDate($product)
    {
        // Check if the date is valid
        if (
            empty($product['available_date'])
            || $product['available_date'] == '0000-00-00'
            || !Validate::isDate($product['available_date'])
        ) {
            return null;
        }

        // Check if it didn't already pass
        $date = new DateTime($product['available_date']);
        if ($date < new DateTime()) {
            return null;
        }

        return $product['available_date'];
    }

    /**
     * @param string $key
     *
     * @return string
     */
    protected function getTranslatedKey($key)
    {
        switch ($key) {
            case 'ean13':
                return $this->translator->trans(
                    'ean13',
                    [],
                    'Shop.Theme.Catalog'
                );
            case 'isbn':
                return $this->translator->trans(
                    'isbn',
                    [],
                    'Shop.Theme.Catalog'
                );
            case 'upc':
                return $this->translator->trans(
                    'upc',
                    [],
                    'Shop.Theme.Catalog'
                );
            case 'mpn':
                return $this->translator->trans(
                    'MPN',
                    [],
                    'Shop.Theme.Catalog'
                );
        }

        return $key;
    }

    /**
     * @return array
     */
    protected function getProductAttributeWhitelist()
    {
        $whitelist = [
            'active',
            'add_to_cart_url',
            'additional_shipping_cost',
            'allow_oosp',
            'attachments',
            'attribute_price',
            'attributes',
            'availability',
            'availability_date',
            'availability_message',
            'available_date',
            'available_for_order',
            'available_later',
            'available_now',
            'cache_default_attribute',
            'canonical_url',
            'category',
            'category_name',
            'condition',
            'cover',
            'customer_group_discount',
            'customizable',
            'customization_required',
            'customizations',
            'date_add',
            'date_upd',
            'delivery_in_stock',
            'delivery_out_stock',
            'description',
            'description_short',
            'discount_amount',
            'discount_amount_to_display',
            'discount_percentage',
            'discount_percentage_absolute',
            'discount_type',
            'ecotax',
            'ecotax_rate',
            'extraContent',
            'extra_properties',
            'features',
            'flags',
            'has_discount',
            'id',
            'id_category_default',
            'id_customization',
            'id_image',
            'id_manufacturer',
            'id_product',
            'id_product_attribute',
            'id_shop_default',
            'id_supplier',
            'id_type_redirected',
            'images',
            'indexed',
            'is_customizable',
            'is_virtual',
            'labels',
            'link',
            'link_rewrite',
            'low_stock_alert',
            'low_stock_threshold',
            'main_variants',
            'manufacturer_name',
            'meta_description',
            'meta_title',
            'minimal_quantity',
            'name',
            'new',
            'nopackprice',
            'on_sale',
            'online_only',
            'out_of_stock',
            'pack',
            'pack_stock_type',
            'packItems',
            'price',
            'price_amount',
            'price_tax_exc',
            'price_without_reduction',
            'quantity',
            'quantity_all_versions',
            'quantity_discounts',
            'quantity_label',
            'quantity_wanted',
            'rate',
            'redirect_type',
            'reduction',
            'reference',
            'reference_to_display',
            'show_availability',
            'show_condition',
            'show_price',
            'show_quantities',
            'specific_prices',
            'tax_name',
            'text_fields',
            'unit_price',
            'unit_price_full',
            'unit_price_ratio',
            'unity',
            'uploadable_files',
            'url',
            'virtual',
            'visibility',
            'weight_unit',
        ];

        if (empty($this->product['show_quantities'])) {
            $whitelist = array_diff($whitelist, ['quantity', 'quantity_all_versions']);
        }

        return $whitelist;
    }

    /**
     * Assemble the same features in one array.
     *
     * @param array $productFeatures
     *
     * @return array
     */
    protected function buildGroupedFeatures(array $productFeatures)
    {
        $valuesByFeatureName = [];
        $groupedFeatures = [];

        // features can either be "raw" (id_feature, id_product_id_feature_value)
        // or "full" (id_feature, name, value)
        // grouping can only be performed if they are "full"
        if (
            empty($productFeatures)
            || !array_key_exists('name', reset($productFeatures))
        ) {
            return [];
        }

        foreach ($productFeatures as $feature) {
            $featureName = $feature['name'];
            // build an array of unique features
            $groupedFeatures[$featureName] = $feature;
            // aggregate feature values separately
            $valuesByFeatureName[$featureName][] = $feature['value'];
        }

        // replace value from features that have multiple values with the ones we aggregated earlier
        foreach ($valuesByFeatureName as $featureName => $values) {
            if (count($values) > 1) {
                $groupedFeatures[$featureName]['value'] = implode(
                    "\n",
                    $values
                );
            }
        }

        return $groupedFeatures;
    }
}

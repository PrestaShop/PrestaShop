<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Adapter\Presenter\Product;

use Language;
use Link;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductLazyArray;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\ValueObject\OutOfStockType;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\DeliveryTimeNoteType;
use PrestaShop\PrestaShop\Core\Product\ProductPresentationSettings;
use Product;
use Symfony\Contracts\Translation\TranslatorInterface;

class ProductLazyArrayTest extends TestCase
{
    protected $runTestInSeparateProcess = false;
    /**
     * @var Configuration|MockObject
     */
    private $mockConfiguration;
    /**
     * @var HookManager
     */
    private $mockHookManager;
    /**
     * @var ImageRetriever
     */
    private $mockImageRetriever;
    /**
     * @var Language
     */
    private $mockLanguage;
    /**
     * @var Link
     */
    private $mockLink;
    /**
     * @var PriceFormatter
     */
    private $mockPriceFormatter;
    /**
     * @var ProductColorsRetriever
     */
    private $mockProductColorsRetriever;
    /**
     * @var ProductPresentationSettings|MockObject
     */
    private $mockProductPresentationSettings;
    /**
     * @var TranslatorInterface
     */
    private $mockTranslatorInterface;
    /**
     * @var array
     */
    private $baseProduct = [
        'id_product' => 0,
        'id_product_attribute' => 0,
        'price' => 0,
        'price_tax_exc' => 0,
        'specific_prices' => 0,
        'reduction' => 0,
        'price_without_reduction' => 0,
        'price_without_reduction_without_tax' => 0,
        'new' => 0,
        'pack' => 0,
        'out_of_stock' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
        'customizable' => 0,
        'active' => 1,
        'minimal_quantity' => 1,
        'is_virtual' => 0,
        'additional_delivery_times' => DeliveryTimeNoteType::TYPE_DEFAULT,
    ];

    private const PRODUCT_DISCONTINUED = 'This product is no longer available for sale.';
    private const PRODUCT_AVAILABLE_NOW = 'This product is available now';
    private const PRODUCT_AVAILABLE_LATER = 'This product is available on backorder';
    private const CONFIGURATION_AVAILABLE_NOW_LABEL = 'This product is available now - default';
    private const CONFIGURATION_AVAILABLE_LATER_LABEL = 'This product is available on backorder - default';
    private const CONFIGURATION_NOT_AVAILABLE_LABEL = 'This product is not available for order';
    private const PRODUCT_ATTRIBUTE_NOT_AVAILABLE = 'Product available with different options';
    private const PRODUCT_WITH_NOT_ENOUGH_STOCK = 'There are not enough products in stock';

    private const COMBINATION_AVAILABLE_NOW = 'This combination is available now';
    private const COMBINATION_AVAILABLE_LATER = 'This combination is available on backorder';

    private const PRODUCT_DELIVERY_TIME_AVAILABLE = '1-2 weeks - product in stock';
    private const PRODUCT_DELIVERY_TIME_OOSBOA = '2-4 weeks - backorder';

    public function setUp(): void
    {
        parent::setUp();

        $this->mockConfiguration = $this->getMockBuilder(Configuration::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockImageRetriever = $this->getMockBuilder(ImageRetriever::class)
            ->disableOriginalConstructor()->getMock();
        $this->mockImageRetriever
            ->method('getAllProductImages')
            ->willReturn([])
        ;

        $this->mockHookManager = $this->getMockBuilder(HookManager::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockLanguage = $this->getMockBuilder(Language::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockLanguage->id = 1;
        $this->mockLanguage
            ->method('getId')
            ->willReturn(1)
        ;
        $this->mockLink = $this->getMockBuilder(Link::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockPriceFormatter = $this->getMockBuilder(PriceFormatter::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockProductColorsRetriever = $this->getMockBuilder(ProductColorsRetriever::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockProductPresentationSettings = $this->getMockBuilder(ProductPresentationSettings::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockTranslatorInterface = $this->getMockBuilder(TranslatorInterface::class)
            ->disableOriginalConstructor()->getMock()
        ;
        $this->mockTranslatorInterface
            ->method('trans')
            ->willReturnCallback(function ($id, array $parameters = [], $domain = null, $locale = null) {
                // Substitute parameters like the real translator, so the placeholder value is checked
                return empty($parameters) ? $id : strtr($id, $parameters);
            })
        ;
    }

    public function testConstructor(): void
    {
        $this->setDefaultConfiguration();

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $this->baseProduct,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );
        $this->assertInstanceOf(ProductLazyArray::class, $productLazyArray);
    }

    public function testAllowOospUsesProvidedValue(): void
    {
        $this->setDefaultConfiguration();

        $product = array_merge($this->baseProduct, [
            'allow_oosp' => 1,
        ]);

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertSame(1, $productLazyArray->getAllowOosp());
    }

    public function testAllowOospIsComputedFromOutOfStock(): void
    {
        $this->setDefaultConfiguration();

        $product = array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
        ]);

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertSame(
            Product::isAvailableWhenOutOfStock($product['out_of_stock']),
            $productLazyArray->getAllowOosp()
        );
    }

    public function testEmbeddedAttributesContainComputedAllowOosp(): void
    {
        $this->setDefaultConfiguration();

        $product = array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
        ]);

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $embeddedAttributes = $productLazyArray->getEmbeddedAttributes();

        $this->assertArrayHasKey('allow_oosp', $embeddedAttributes);
        $this->assertSame(
            Product::isAvailableWhenOutOfStock($product['out_of_stock']),
            $embeddedAttributes['allow_oosp']
        );
    }

    /**
     * @param array $product
     * @param string $availabilityMessage
     */
    #[DataProvider('providerQuantityInformationCases')]
    public function testQuantityInformations(
        array $product,
        string $availabilityMessage
    ): void {
        $language = $this->mockLanguage;

        $this->mockProductPresentationSettings
            ->method('shouldShowPrice')
            ->willReturn(true);

        // We will need to fake Prestashop default labels set in configuration
        $this->mockConfiguration
            ->method('get')
            ->willReturnCallback(function (string $key) use ($language) {
                if ('PS_LABEL_OOS_PRODUCTS_BOD' === $key) {
                    return [
                        $language->id => self::CONFIGURATION_NOT_AVAILABLE_LABEL,
                    ];
                }
                if ('PS_LABEL_OOS_PRODUCTS_BOA' === $key) {
                    return [
                        $language->id => self::CONFIGURATION_AVAILABLE_LATER_LABEL,
                    ];
                }
                if ('PS_LABEL_IN_STOCK_PRODUCTS' === $key) {
                    return [
                        $language->id => self::CONFIGURATION_AVAILABLE_NOW_LABEL,
                    ];
                }

                return true;
            })
        ;

        $this->mockProductPresentationSettings->showLabelOOSListingPages = true;
        $this->mockProductPresentationSettings->stock_management_enabled = true;
        $this->mockProductPresentationSettings->showPrices = true;
        $this->mockProductPresentationSettings->catalog_mode = false;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertEquals($availabilityMessage, $productLazyArray->availability_message);
    }

    /**
     * The hint shown under the availability message when the chosen version cannot be ordered but
     * another one can. The translator mock returns the wording it is given, so this pins the wording
     * itself, which no other case in this file does.
     *
     * @param array $product
     * @param string|null $expectedSubmessage
     */
    #[DataProvider('providerAvailabilitySubmessageCases')]
    public function testAvailabilitySubmessage(
        array $product,
        ?string $expectedSubmessage
    ): void {
        $this->setDefaultConfiguration();

        $this->mockProductPresentationSettings
            ->method('shouldShowPrice')
            ->willReturn(true);
        $this->mockProductPresentationSettings->showLabelOOSListingPages = true;
        $this->mockProductPresentationSettings->stock_management_enabled = true;
        $this->mockProductPresentationSettings->showPrices = true;
        $this->mockProductPresentationSettings->catalog_mode = false;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertSame($expectedSubmessage, $productLazyArray->availability_submessage);
    }

    public function providerAvailabilitySubmessageCases(): iterable
    {
        // Out of stock, backorders denied, has combinations, another one is in stock.
        $outOfStockWithAnotherVersionAvailable = array_merge($this->baseProduct, [
            'show_price' => 1,
            'quantity' => 0,
            'stock_quantity' => 0,
            'quantity_wanted' => 1,
            'show_availability' => 1,
            'available_date' => false,
            'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
            'cache_default_attribute' => 1,
            'quantity_all_versions' => 5,
        ]);

        yield 'another version in stock' => [
            $outOfStockWithAnotherVersionAvailable,
            'Other product variations available',
        ];

        yield 'no other version in stock' => [
            array_merge($outOfStockWithAnotherVersionAvailable, ['quantity_all_versions' => 0]),
            null,
        ];

        yield 'product without combinations' => [
            array_merge($outOfStockWithAnotherVersionAvailable, ['cache_default_attribute' => 0]),
            null,
        ];
    }

    /**
     * @dataProvider providerLastRemainingItemsCases
     */
    public function testLastRemainingItemsMessageCarriesTheStock(
        array $product,
        int $lastRemainingItems,
        string $expectedAvailability,
        string $expectedMessage
    ): void {
        $this->setDefaultConfiguration();

        $this->mockProductPresentationSettings
            ->method('shouldShowPrice')
            ->willReturn(true);
        $this->mockProductPresentationSettings->showLabelOOSListingPages = true;
        $this->mockProductPresentationSettings->stock_management_enabled = true;
        $this->mockProductPresentationSettings->showPrices = true;
        $this->mockProductPresentationSettings->catalog_mode = false;
        $this->mockProductPresentationSettings->lastRemainingItems = $lastRemainingItems;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertSame($expectedAvailability, $productLazyArray['availability']);
        $this->assertSame($expectedMessage, $productLazyArray->availability_message);
    }

    public function providerLastRemainingItemsCases(): iterable
    {
        $lowStock = array_merge($this->baseProduct, [
            'show_price' => 1,
            'quantity' => 3,
            'stock_quantity' => 3,
            'quantity_wanted' => 1,
            'show_availability' => 1,
            'available_date' => false,
            'available_now' => self::PRODUCT_AVAILABLE_NOW,
            'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
        ]);

        yield 'stock below the threshold' => [$lowStock, 5, 'last_remaining_items', 'Only 3 left in stock'];
        yield 'quantity wanted does not change the number' => [
            array_merge($lowStock, ['quantity_wanted' => 2]),
            5,
            'last_remaining_items',
            'Only 3 left in stock',
        ];
        yield 'stock above the threshold' => [$lowStock, 2, 'in_stock', self::PRODUCT_AVAILABLE_NOW];
        yield 'stock above the threshold, quantity wanted below it' => [
            array_merge($lowStock, ['quantity' => 6, 'stock_quantity' => 6, 'quantity_wanted' => 2]),
            5,
            'in_stock',
            self::PRODUCT_AVAILABLE_NOW,
        ];
    }

    /**
     * @param array $product
     * @param string|null $deliveryInformationMessage
     */
    #[DataProvider('providerDeliveryInformationCases')]
    public function testDeliveryInformation(
        array $product,
        ?string $deliveryInformationMessage
    ): void {
        $language = $this->mockLanguage;

        $this->mockProductPresentationSettings
            ->method('shouldShowPrice')
            ->willReturn(true);

        $this->mockConfiguration
            ->method('get')
            ->willReturnCallback(function (string $key) use ($language) {
                if ('PS_LABEL_DELIVERY_TIME_AVAILABLE' === $key) {
                    return [
                        $language->id => self::PRODUCT_DELIVERY_TIME_AVAILABLE,
                    ];
                }

                if ('PS_LABEL_DELIVERY_TIME_OOSBOA' === $key) {
                    return [
                        $language->id => self::PRODUCT_DELIVERY_TIME_OOSBOA,
                    ];
                }

                return true;
            })
        ;

        $this->mockProductPresentationSettings->showLabelOOSListingPages = true;
        $this->mockProductPresentationSettings->stock_management_enabled = true;
        $this->mockProductPresentationSettings->showPrices = true;
        $this->mockProductPresentationSettings->catalog_mode = false;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );

        $this->assertEquals($deliveryInformationMessage, $productLazyArray->getDeliveryInformation());
    }

    public function providerDeliveryInformationCases(): iterable
    {
        $product = array_merge(
            $this->baseProduct, [
                'show_availability' => 1,
                'available_date' => false,
                'available_for_order' => 1,
                'show_price' => 1,
            ]
        );

        /*
         * If the product is in stock, we should see the delivery information for available products
         */
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 1000,
                    'quantity' => 1000,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
                ]
            ),
            self::PRODUCT_DELIVERY_TIME_AVAILABLE,
        ];

        /*
         * If the product is out of stock and backorders are not allowed, we should not see any delivery information
         */
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            null,
        ];

        /*
         * If the product is out of stock and backorders are allowed, we should see delivery information
         */
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::PRODUCT_DELIVERY_TIME_OOSBOA,
        ];

        /*
         * In case of virtual products, we should not display delivery information
         */
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                    'is_virtual' => 1,
                ]
            ),
            null,
        ];

        /*
         * Test that we get different delivery information depending on additional_delivery_times.
         * If it's 0, we should not get any delivery information.
         * If it's 1, we should get the default delivery information.
         * If it's 2, we should get the product delivery information.
         */
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                    'additional_delivery_times' => DeliveryTimeNoteType::TYPE_NONE,
                ]
            ),
            null,
        ];
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                    'additional_delivery_times' => DeliveryTimeNoteType::TYPE_DEFAULT,
                ]
            ),
            self::PRODUCT_DELIVERY_TIME_AVAILABLE,
        ];
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                    'additional_delivery_times' => DeliveryTimeNoteType::TYPE_SPECIFIC,
                    'delivery_in_stock' => 'Delivered in next century',
                ]
            ),
            'Delivered in next century',
        ];
    }

    public function providerQuantityInformationCases(): iterable
    {
        $product = array_merge(
            $this->baseProduct, ['show_price' => 1]
        );

        /* PRODUCTS WITHOUT COMBINATIONS */
        // Product in stock, backorders enabled
        // Product labels filled
        // Should return available now label filled on product
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 1000,
                    'quantity' => 1000,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
                ]
            ),
            self::PRODUCT_AVAILABLE_NOW,
        ];

        // Product in stock
        // Product labels NOT filled
        // Should return available now label from PS configuration
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 1000,
                    'quantity' => 1000,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
                ]
            ),
            self::CONFIGURATION_AVAILABLE_NOW_LABEL,
        ];

        // Product in stock, backorders disabled, user requesting more than in stock
        // Product labels filled
        // Should return 'not enough in stock message' hardcoded in the lazy array
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_WITH_NOT_ENOUGH_STOCK,
        ];

        // Discontinued product
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 0,
                    'stock_quantity' => 0,
                    'quantity' => 0,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                    'active' => 0,
                ]
            ),
            self::PRODUCT_DISCONTINUED,
        ];

        // Product out stock, backorders disabled
        // Product labels filled
        // Should return available later label from product
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 0,
                    'quantity' => 0,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_AVAILABLE_LATER,
        ];

        // Product out stock, backorders disabled
        // Product labels NOT filled
        // Should return available later label from PS configuration
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 0,
                    'quantity' => 0,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::CONFIGURATION_NOT_AVAILABLE_LABEL,
        ];

        // Product out stock, backorders enabled
        // Product labels filled
        // Should return available later label from product
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::PRODUCT_AVAILABLE_LATER,
        ];

        // Product out stock, backorders enabled
        // Product labels NOT filled
        // Should return available later label from PS configuration
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 0,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::CONFIGURATION_AVAILABLE_LATER_LABEL,
        ];

        /* PRODUCTS WITH COMBINATIONS */
        // Combination in stock, backorders disabled, user requesting more than in stock
        // Product labels filled
        // Should return 'not enough in stock message' hardcoded in lazy array
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 10,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_WITH_NOT_ENOUGH_STOCK,
        ];

        // Combination in stock, backorders enabled, user requesting more than in stock
        // Product labels filled
        // Should return available later label from product
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::PRODUCT_AVAILABLE_LATER,
        ];

        // Combination in stock, backorders enabled, user requesting more than in stock
        // Product labels NOT filled
        // Should return available later label from PS configuration
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::CONFIGURATION_AVAILABLE_LATER_LABEL,
        ];

        // Combination in stock, backorders disabled, user requesting more than in stock
        // Product labels filled
        // Should return not available label from PS configuration
        // (this label is not configurable per product or per combination)
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_wanted' => 5,
                    'stock_quantity' => 4,
                    'quantity' => 4,
                    'quantity_all_versions' => 4,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_WITH_NOT_ENOUGH_STOCK,
        ];

        /* PRODUCTS WITH COMBINATIONS AND COMBINATION SPECIFIC DATA */
        // Data in front office have following structure, let's fake it for our product
        $product['attributes'] = [
            1 => [
                'id_attribute' => 1,
                'id_attribute_group' => 1,
                'available_now' => self::COMBINATION_AVAILABLE_NOW,
                'available_later' => self::COMBINATION_AVAILABLE_LATER,
            ],
            2 => [
                'id_attribute' => 8,
                'id_attribute_group' => 2,
                'available_now' => self::COMBINATION_AVAILABLE_NOW,
                'available_later' => self::COMBINATION_AVAILABLE_LATER,
            ],
        ];

        // Combination in stock
        // Product labels filled, combination labels filled
        // Should return available now label from combination
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 1000,
                    'quantity' => 1000,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::COMBINATION_AVAILABLE_NOW,
        ];

        // Combination in stock
        // Product labels NOT filled, combination labels filled
        // Should return available now label from combination
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 1,
                    'stock_quantity' => 1000,
                    'quantity' => 1000,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::COMBINATION_AVAILABLE_NOW,
        ];

        // Combination in stock, backorders disabled, user requesting more than in stock
        // Product labels filled, combination labels filled
        // Should return 'not enough in stock message' hardcoded in lazy array
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 10,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_WITH_NOT_ENOUGH_STOCK,
        ];

        // Combination in stock, backorders enabled, user requesting more than in stock
        // Product labels filled, combination labels filled
        // Should return available later label from combination
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::COMBINATION_AVAILABLE_LATER,
        ];

        // Combination in stock, backorders enabled, user requesting more than in stock
        // Product labels NOT filled, combination labels filled
        // Should return available later label from combination
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_all_versions' => 1000,
                    'quantity_wanted' => 11,
                    'stock_quantity' => 10,
                    'quantity' => 10,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => [],
                    'available_later' => [],
                    'availability_message' => self::PRODUCT_ATTRIBUTE_NOT_AVAILABLE,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
                ]
            ),
            self::COMBINATION_AVAILABLE_LATER,
        ];

        // Combination in stock, backorders disabled, user requesting more than in stock
        // Product labels filled, combination labels filled
        // Should return not available label from PS configuration
        // (this label is not configurable per product or per combination)
        yield [
            array_merge(
                $product,
                [
                    'cache_default_attribute' => 1,
                    'quantity_wanted' => 5,
                    'stock_quantity' => 4,
                    'quantity' => 4,
                    'quantity_all_versions' => 4,
                    'show_availability' => 1,
                    'available_date' => false,
                    'available_now' => self::PRODUCT_AVAILABLE_NOW,
                    'available_later' => self::PRODUCT_AVAILABLE_LATER,
                    'allow_oosp' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
                ]
            ),
            self::PRODUCT_WITH_NOT_ENOUGH_STOCK,
        ];
    }

    /**
     * @param array $product
     * @param array $expectedFlags
     */
    #[DataProvider('provideFlagsCases')]
    public function testFlags(array $product, array $expectedFlags): void
    {
        $this->setDefaultConfiguration();

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );
        $flags = $productLazyArray->getFlags();

        $this->assertIsArray($flags);
        $this->assertEquals($expectedFlags, $flags);
    }

    public function provideFlagsCases(): iterable
    {
        // Label : None
        yield [$this->baseProduct, []];

        // Label : New
        $product = array_merge($this->baseProduct, ['new' => 1]);
        yield [$product, [
            'new' => [
                'type' => 'new',
                'label' => 'New',
            ],
        ]];

        // Label : Pack
        $product = array_merge($this->baseProduct, ['pack' => 1]);
        yield [$product, [
            'pack' => [
                'type' => 'pack',
                'label' => 'Pack',
            ],
        ]];
    }

    /**
     * @param array $product
     * @param array $expected
     * @param bool $configOrderOutOfStock
     */
    #[DataProvider('provideFlagOutOfStockCases')]
    public function testFlagsOutOfStock(
        array $product,
        array $expected,
        bool $configOrderOutOfStock
    ): void {
        $language = $this->mockLanguage;

        $this->mockConfiguration
            ->method('getBoolean')
            ->willReturnCallback(function (string $key) use ($configOrderOutOfStock) {
                if ($key === 'PS_ORDER_OUT_OF_STOCK') {
                    return $configOrderOutOfStock;
                }

                return true;
            })
        ;
        $this->mockConfiguration
            ->method('get')
            ->willReturnCallback(function (string $key) use ($language) {
                if ($key === 'PS_LABEL_OOS_PRODUCTS_BOD') {
                    return [
                        $language->id => 'Out-of-Stock',
                    ];
                }

                return true;
            })
        ;
        $this->mockProductPresentationSettings->showLabelOOSListingPages = true;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );
        $flags = $productLazyArray->getFlags();

        $this->assertIsArray($flags);
        $this->assertEquals($expected, $flags);
    }

    public function provideFlagOutOfStockCases(): iterable
    {
        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
            'quantity' => 0,
        ]), [
            'out_of_stock' => [
                'type' => 'out_of_stock',
                'label' => 'Out-of-Stock',
            ],
        ], true];

        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_NOT_AVAILABLE,
            'quantity' => 1,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_AVAILABLE,
            'quantity' => 0,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
            'quantity' => 0,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
            'quantity' => 0,
        ]), [
            'out_of_stock' => [
                'type' => 'out_of_stock',
                'label' => 'Out-of-Stock',
            ],
        ], false];

        yield [array_merge($this->baseProduct, [
            'out_of_stock' => OutOfStockType::OUT_OF_STOCK_DEFAULT,
            'quantity' => 1,
        ]), [], false];

        yield 'combination in stock' => [array_merge($this->baseProduct, [
            'id_product_attribute' => 1,
            'quantity' => 2,
            'quantity_all_versions' => 2,
        ]), [], false];

        yield 'combination out of stock, another one in stock' => [array_merge($this->baseProduct, [
            'id_product_attribute' => 1,
            'quantity' => 0,
            'quantity_all_versions' => 3,
        ]), [], false];

        yield 'combination in stock, product stock negative' => [array_merge($this->baseProduct, [
            'id_product_attribute' => 1,
            'quantity' => 2,
            'quantity_all_versions' => -3,
        ]), [], false];

        yield 'all combinations out of stock' => [array_merge($this->baseProduct, [
            'id_product_attribute' => 1,
            'quantity' => 0,
            'quantity_all_versions' => 0,
        ]), [
            'out_of_stock' => [
                'type' => 'out_of_stock',
                'label' => 'Out-of-Stock',
            ],
        ], false];

        yield 'combination with a negative stock' => [array_merge($this->baseProduct, [
            'id_product_attribute' => 1,
            'quantity' => -2,
            'quantity_all_versions' => -2,
        ]), [
            'out_of_stock' => [
                'type' => 'out_of_stock',
                'label' => 'Out-of-Stock',
            ],
        ], false];
    }

    /**
     * @param array $product
     * @param array $expected
     * @param bool $settingsCatalogMode
     */
    #[DataProvider('provideFlagPriceCases')]
    public function testFlagsPrice(
        array $product,
        array $expected,
        bool $settingsCatalogMode
    ): void {
        $this->mockProductPresentationSettings
            ->method('shouldShowPrice')
            ->willReturn(true);
        $this->mockProductPresentationSettings->catalog_mode = $settingsCatalogMode;

        $productLazyArray = new ProductLazyArray(
            $this->mockProductPresentationSettings,
            $product,
            $this->mockLanguage,
            $this->mockImageRetriever,
            $this->mockLink,
            $this->mockPriceFormatter,
            $this->mockProductColorsRetriever,
            $this->mockTranslatorInterface,
            $this->mockHookManager,
            $this->mockConfiguration
        );
        $flags = $productLazyArray->getFlags();

        $this->assertIsArray($flags);
        $this->assertEquals($expected, $flags);
    }

    public function provideFlagPriceCases(): iterable
    {
        yield [array_merge($this->baseProduct, [
            'show_price' => false,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => false,
            'reduction' => false,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => true,
            'on_sale' => false,
            'reduction' => false,
        ]), [
            'online-only' => [
                'type' => 'online-only',
                'label' => 'Online only',
            ],
        ], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => true,
            'reduction' => false,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => true,
            'reduction' => false,
        ]), [], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => true,
            'reduction' => false,
        ]), [
            'on-sale' => [
                'type' => 'on-sale',
                'label' => 'On sale!',
            ],
        ], false];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => false,
            'reduction' => true,
        ]), [
            'discount' => [
                'type' => 'discount',
                'label' => 'Reduced price',
            ],
        ], true];

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => false,
            'reduction' => true,
            'discount_type' => '',
        ]), [
            'discount' => [
                'type' => 'discount',
                'label' => 'Reduced price',
            ],
        ], true];

        /*
         *
        No testable because use of Legacy Tools::displayNumber

        yield [array_merge($this->baseProduct, [
            'show_price' => true,
            'online_only' => false,
            'on_sale' => false,
            'reduction' => true,
            'specific_prices' => [
                'reduction_type' => 'percentage',
                'reduction' => '50',
            ],
        ]), [
            'discount' => [
                'type' => 'discount',
                'label' => 'Expected Value',
            ]
        ], true];
        */
    }

    private function setDefaultConfiguration(): void
    {
        $this->mockConfiguration
            ->method('get')
            ->willReturn(true)
        ;
    }
}

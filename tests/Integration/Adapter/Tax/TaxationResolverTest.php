<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Tax;

use Address;
use Cart;
use Configuration;
use Country;
use Currency;
use Group;
use ObjectModel;
use Order;
use PrestaShop\PrestaShop\Adapter\Tax\TaxationResolver;
use Product;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tax;
use TaxRule;
use TaxRulesGroup;

class TaxationResolverTest extends KernelTestCase
{
    private const VAT_NUMBER = 'DE123456789';
    private const CONFIGURATION_KEYS = [
        'PS_COUNTRY_DEFAULT',
        'PS_SHOP_CODE',
        'PS_SHOP_COUNTRY_ID',
        'PS_SHOP_STATE_ID',
        'PS_TAX',
        'PS_TAX_ADDRESS_TYPE',
        TaxationResolver::FORCE_TAX_IN_SHOP_COUNTRY,
        'VATNUMBER_COUNTRY',
        'VATNUMBER_MANAGEMENT',
    ];

    private static array $previousConfiguration = [];
    private static int $shopCountryId;
    private static int $foreignCountryId;
    private static Address $shopCountryAddress;
    private static Address $foreignAddress;

    private TaxationResolver $resolver;

    /**
     * @var ObjectModel[]
     */
    private array $createdObjects = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        Configuration::loadConfiguration();
        foreach (self::CONFIGURATION_KEYS as $key) {
            self::$previousConfiguration[$key] = Configuration::get($key);
        }

        self::$shopCountryId = (int) Country::getByIso('FR');
        self::$foreignCountryId = (int) Country::getByIso('DE');
        self::$shopCountryAddress = self::createAddress(self::$shopCountryId);
        self::$foreignAddress = self::createAddress(self::$foreignCountryId, self::VAT_NUMBER);
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreConfiguration();
        self::$shopCountryAddress->delete();
        self::$foreignAddress->delete();

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::restoreConfiguration();
        Configuration::updateValue('PS_SHOP_COUNTRY_ID', self::$shopCountryId);
        Configuration::updateValue('VATNUMBER_COUNTRY', self::$shopCountryId);
        Configuration::updateValue('VATNUMBER_MANAGEMENT', 1);
        Configuration::updateValue('PS_TAX', 1);

        $this->resolver = self::getContainer()->get(TaxationResolver::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->createdObjects) as $object) {
            $object->delete();
        }
        $this->createdObjects = [];

        parent::tearDown();
    }

    /**
     * @dataProvider provideTaxAddresses
     */
    public function testTaxAddress(string $configuredType, bool $forced, bool $deliveredInShopCountry, bool $expectDelivery): void
    {
        Configuration::updateValue('PS_TAX_ADDRESS_TYPE', $configuredType);
        Configuration::updateValue(TaxationResolver::FORCE_TAX_IN_SHOP_COUNTRY, (int) $forced);

        $delivery = $deliveredInShopCountry ? self::$shopCountryAddress : self::$foreignAddress;
        $invoice = $deliveredInShopCountry ? self::$foreignAddress : self::$shopCountryAddress;
        $expected = $expectDelivery ? $delivery : $invoice;

        $this->assertSame($expectDelivery, $this->resolver->isBasedOnDeliveryAddress((int) $delivery->id));
        $this->assertSame((int) $expected->id, $this->resolver->getAddressId((int) $delivery->id, (int) $invoice->id));

        $taxation = $this->resolver->resolve((int) $delivery->id, (int) $invoice->id);
        $this->assertSame((int) $expected->id, $taxation->addressId);
        $this->assertSame((int) $expected->id_country, $taxation->countryId);

        $cart = new Cart();
        $cart->id_address_delivery = (int) $delivery->id;
        $cart->id_address_invoice = (int) $invoice->id;
        $this->assertSame((int) $delivery->id, $cart->getTaxAddressId(), 'A cart which is not saved is taxed on its delivery address');

        $cart->id_currency = Currency::getDefaultCurrencyId();
        $cart->save();
        $this->createdObjects[] = $cart;
        $this->assertSame((int) $expected->id, $cart->getTaxAddressId());
        $this->assertSame($expectDelivery, $cart->isTaxBasedOnDeliveryAddress());
        $this->assertSame((int) $expected->id_country, (int) $cart->getTaxCountry()->id);

        $order = new Order();
        $order->id_address_delivery = (int) $delivery->id;
        $order->id_address_invoice = (int) $invoice->id;
        $this->assertSame((int) $expected->id, $order->getTaxAddressId());
    }

    public function provideTaxAddresses(): iterable
    {
        yield 'delivery based' => ['id_address_delivery', false, false, true];
        yield 'invoice based' => ['id_address_invoice', false, true, false];
        yield 'invoice based, forced, delivered in shop country' => ['id_address_invoice', true, true, true];
        yield 'invoice based, forced, delivered abroad' => ['id_address_invoice', true, false, false];
    }

    public function testBuyerInvoicedAbroadPaysTaxWhenDeliveredInShopCountry(): void
    {
        Configuration::updateValue('PS_TAX_ADDRESS_TYPE', 'id_address_invoice');
        $product = $this->createProductTaxedInShopCountry(100.0, 20);
        $deliveryId = (int) self::$shopCountryAddress->id;
        $invoiceId = (int) self::$foreignAddress->id;

        $taxation = $this->resolver->resolve($deliveryId, $invoiceId);
        $this->assertTrue($taxation->vatExempt);
        $this->assertEqualsWithDelta(100.0, $this->getPriceWithTax($product, $taxation->addressId), 0.000001);

        Configuration::updateValue(TaxationResolver::FORCE_TAX_IN_SHOP_COUNTRY, 1);

        $taxation = $this->resolver->resolve($deliveryId, $invoiceId);
        $this->assertFalse($taxation->vatExempt);
        $this->assertEqualsWithDelta(120.0, $this->getPriceWithTax($product, $taxation->addressId), 0.000001);
    }

    public function testVatNumberDoesNotExemptDeliveriesInShopCountryWhenForced(): void
    {
        // The VAT number module can be set on another country than the shop one
        Configuration::updateValue('VATNUMBER_COUNTRY', self::$foreignCountryId);
        $this->assertTrue($this->resolver->isVatExempt(self::$shopCountryId, self::VAT_NUMBER));

        Configuration::updateValue(TaxationResolver::FORCE_TAX_IN_SHOP_COUNTRY, 1);
        $this->assertFalse($this->resolver->isVatExempt(self::$shopCountryId, self::VAT_NUMBER));
    }

    public function testVatExemptionIsKeptOutsideShopCountry(): void
    {
        Configuration::updateValue(TaxationResolver::FORCE_TAX_IN_SHOP_COUNTRY, 1);

        $this->assertTrue($this->resolver->resolveForAddress((int) self::$foreignAddress->id)->vatExempt);
        $this->assertFalse($this->resolver->resolveForAddress((int) self::$shopCountryAddress->id)->vatExempt);
        $this->assertFalse($this->resolver->isVatExempt(self::$foreignCountryId, ''));
        $this->assertFalse($this->resolver->isVatExempt(self::$shopCountryId, 'FR12345678901'));

        Configuration::updateValue('VATNUMBER_MANAGEMENT', 0);
        $this->assertFalse($this->resolver->resolveForAddress((int) self::$foreignAddress->id)->vatExempt);
    }

    public function testLocationWithoutAddress(): void
    {
        Configuration::updateValue('PS_SHOP_STATE_ID', 7);
        Configuration::updateValue('PS_SHOP_CODE', '75001');

        $fromContext = $this->resolver->resolveWithoutAddress(self::$foreignCountryId);
        $this->assertSame([0, self::$foreignCountryId, 0, '0'], [$fromContext->addressId, $fromContext->countryId, $fromContext->stateId, $fromContext->postcode]);

        $fromShop = $this->resolver->resolveWithoutAddress(self::$shopCountryId);
        $this->assertSame([self::$shopCountryId, 7, '75001'], [$fromShop->countryId, $fromShop->stateId, $fromShop->postcode]);
        $this->assertEquals($fromShop, $this->resolver->resolveWithoutAddress(0));

        Configuration::updateValue('PS_SHOP_COUNTRY_ID', 0);
        Configuration::updateValue('PS_COUNTRY_DEFAULT', self::$foreignCountryId);
        $fromDefault = $this->resolver->resolveWithoutAddress(0);
        $this->assertSame([self::$foreignCountryId, 0, '0'], [$fromDefault->countryId, $fromDefault->stateId, $fromDefault->postcode]);
    }

    public function testCountryFallsBackToDefaultCountry(): void
    {
        Configuration::updateValue('PS_COUNTRY_DEFAULT', self::$foreignCountryId);

        $this->assertSame(self::$shopCountryId, $this->resolver->getCountryId((int) self::$shopCountryAddress->id));
        $this->assertSame(self::$foreignCountryId, $this->resolver->getCountryId(0));
    }

    public function testTaxEnabled(): void
    {
        $this->assertTrue($this->resolver->isTaxEnabled());

        Configuration::updateValue('PS_TAX', 0);
        $this->assertFalse($this->resolver->isTaxEnabled());
    }

    public function testVatExemptBuyerSeesPricesTaxExcluded(): void
    {
        $group = new Group((int) Configuration::get('PS_CUSTOMER_GROUP'));
        $previousMethod = $group->price_display_method;
        $group->price_display_method = PS_TAX_INC;
        $group->update();
        Group::clearCachedValues();

        try {
            $this->assertSame(PS_TAX_INC, $this->resolver->getPriceDisplayMethod((int) $group->id));
            $this->assertSame(PS_TAX_INC, $this->resolver->getPriceDisplayMethod((int) $group->id, (int) self::$shopCountryAddress->id));
            $this->assertSame(PS_TAX_EXC, $this->resolver->getPriceDisplayMethod((int) $group->id, (int) self::$foreignAddress->id));
        } finally {
            $group->price_display_method = $previousMethod;
            $group->update();
            Group::clearCachedValues();
        }
    }

    private function getPriceWithTax(Product $product, int $addressId): float
    {
        return (float) Product::getPriceStatic((int) $product->id, true, null, 6, null, false, true, 1, false, null, null, $addressId);
    }

    private function createProductTaxedInShopCountry(float $price, int $rate): Product
    {
        $languageId = (int) Configuration::get('PS_LANG_DEFAULT');

        $tax = new Tax(null, $languageId);
        $tax->name = $rate . '% shop country';
        $tax->rate = $rate;
        $tax->active = true;
        $tax->save();

        $taxRulesGroup = new TaxRulesGroup(null, $languageId);
        $taxRulesGroup->name = $rate . '% shop country';
        $taxRulesGroup->active = true;
        $taxRulesGroup->save();

        $taxRule = new TaxRule(null, $languageId);
        $taxRule->id_tax = $tax->id;
        $taxRule->id_country = self::$shopCountryId;
        $taxRule->id_tax_rules_group = $taxRulesGroup->id;
        $taxRule->save();

        $product = new Product(null, false, $languageId);
        $product->id_tax_rules_group = (int) $taxRulesGroup->id;
        $product->name = 'Taxed in shop country';
        $product->price = $price;
        $product->link_rewrite = 'taxed-in-shop-country';
        $product->save();
        array_push($this->createdObjects, $tax, $taxRulesGroup, $taxRule, $product);

        return $product;
    }

    private static function restoreConfiguration(): void
    {
        foreach (self::$previousConfiguration as $key => $value) {
            if ($value === false) {
                Configuration::deleteByName($key);
            } else {
                Configuration::updateValue($key, $value);
            }
        }
    }

    private static function createAddress(int $countryId, string $vatNumber = ''): Address
    {
        $address = new Address();
        $address->id_country = $countryId;
        $address->vat_number = $vatNumber;
        $address->alias = 'Tax address';
        $address->lastname = 'Doe';
        $address->firstname = 'John';
        $address->address1 = '1 Main Street';
        $address->city = 'City';
        $address->postcode = '75001';
        $address->add();

        return $address;
    }
}

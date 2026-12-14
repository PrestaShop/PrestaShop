<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context;

use Behat\Behat\Context\Environment\InitializedContextEnvironment;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\TableNode;
use Cache;
use Cart;
use Combination;
use Configuration;
use Context;
use Customization;
use CustomizationField;
use Pack;
use PrestaShop\PrestaShop\Core\Foundation\IoC\Exception;
use Product;
use RuntimeException;
use SpecificPrice;
use StockAvailable;
use TaxRulesGroup;
use Tests\Integration\Behaviour\Features\Context\Util\CombinationDetails;
use Tests\Integration\Behaviour\Features\Context\Util\ProductCombinationFactory;

class LegacyProductFeatureContext extends AbstractPrestaShopFeatureContext
{
    use CartAwareTrait;

    /**
     * @var Product[]
     */
    protected $products = [];

    /**
     * @var Combination[][]
     */
    protected $combinations = [];

    /**
     * @var SpecificPrice[][]
     */
    protected $specificPrices = [];

    /**
     * @var Customization[]
     */
    protected $customizationsInCart = [];

    /**
     * @var CustomizationField[][]
     */
    protected $customizationFields = [];

    /**
     * @var Customization[]
     */
    protected $previousCustomizationsInCart = [];

    /**
     * @var CategoryFeatureContext
     */
    protected $categoryFeatureContext;

    /** @BeforeScenario */
    public function before(BeforeScenarioScope $scope)
    {
        /** @var InitializedContextEnvironment $environment */
        $environment = $scope->getEnvironment();
        /** @var CategoryFeatureContext $categoryFeatureContext */
        $categoryFeatureContext = $environment->getContext(CategoryFeatureContext::class);

        $this->categoryFeatureContext = $categoryFeatureContext;
    }

    /* PRODUCTS */

    /**
     * @param string $productName
     *
     * @return Product
     */
    public function getProductWithName(string $productName): Product
    {
        $idShop = (int) Context::getContext()->shop->id !== (int) Configuration::get('PS_SHOP_DEFAULT') ?
            (string) Context::getContext()->shop->id : '';

        return $this->products[$productName . $idShop];
    }

    /**
     * @param Product $product
     */
    private function addProduct(Product $product): void
    {
        $idShop = (int) Context::getContext()->shop->id !== (int) Configuration::get('PS_SHOP_DEFAULT') ?
            (string) Context::getContext()->shop->id : '';
        $this->products[$product->name . $idShop] = $product;
    }

    /**
     * @param string $productName
     *
     * @return bool
     */
    private function hasProduct(string $productName): bool
    {
        $idShop = (int) Context::getContext()->shop->id !== (int) Configuration::get('PS_SHOP_DEFAULT') ?
            (string) Context::getContext()->shop->id : '';

        return isset($this->products[$productName . $idShop]);
    }

    /**
     * Force update of the cached instance of a product, important when the content was modified in DB and not via
     * the cached instance. Updating the cached instance makes it up to date with the DB, thus if it is used to update
     * some other data relying on the cached instance the cached data won't be forced into the DB and won't erase
     * intermediate changes.
     *
     * @param string $productName
     */
    private function updateCachedProduct(string $productName): void
    {
        $idShop = (int) Context::getContext()->shop->id !== (int) Configuration::get('PS_SHOP_DEFAULT') ?
            (string) Context::getContext()->shop->id : '';

        if (isset($this->products[$productName . $idShop])) {
            $cachedProduct = $this->products[$productName . $idShop];
            $this->products[$productName . $idShop] = new Product($cachedProduct->id, false, null, (int) $idShop);
        }
    }

    /**
     * Same as previous one but for cached combinations.
     *
     * @param string $productName
     * @param string $combinationName
     */
    private function updateCachedCombination(string $productName, string $combinationName): void
    {
        if (isset($this->combinations[$productName][$combinationName])) {
            $idShop = (int) Context::getContext()->shop->id !== (int) Configuration::get('PS_SHOP_DEFAULT') ?
                (string) Context::getContext()->shop->id : '';

            $cachedCombination = $this->combinations[$productName][$combinationName];
            $this->combinations[$productName][$combinationName] = new Combination($cachedCombination->id, null, (int) $idShop);
        }
    }

    /**
     * @param string $productName
     * @param string $combinationName
     *
     * @return Combination
     */
    public function getCombinationWithName(string $productName, string $combinationName): Combination
    {
        return $this->combinations[$productName][$combinationName];
    }

    /**
     * @Given /^there is a product in the catalog named "(.+)" with a price of (\d+\.\d+) and (\d+) items in stock$/
     */
    public function thereIsAProductWithNameAndPriceAndQuantity($productName, $price, $productQuantity)
    {
        $this->createProduct($productName, $price, $productQuantity);
    }

    /**
     * @When /^I add (\d+) items? of product "(.+)" in my cart$/
     */
    public function iAddProductNamedInMyCartWithQuantity($productQuantity, $productName)
    {
        $this->checkProductWithNameExists($productName);
        $result = $this->getCurrentCart()->updateQty($productQuantity, $this->getProductWithName($productName)->id);
        if (!$result) {
            throw new RuntimeException(sprintf('Expects true, got %s instead', $result));
        }
    }

    /**
     * @When /^I change quantity of product "(.+)" in my cart with quantity (\d+) and operator (up|down|nothing), result of change is (OK|KO)$/
     */
    public function iChangeProductQuantityInMyCart($productName, $productQuantity, $operator, $expectedStr)
    {
        $this->checkProductWithNameExists($productName);
        $expected = $expectedStr == 'OK';
        $result = $this->getCurrentCart()->updateQty($productQuantity, $this->getProductWithName($productName)->id, null, false, $operator);
        if ($expected != $result) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $expected, $result));
        }
    }

    /**
     * @Then /^my cart should contain (\d+) units of product "(.+)", (excluding|including) items in pack$/
     */
    public function quantityOfProductNamedInMyCartShouldBe($productQuantity, $productName, $packItemsIncluded = null)
    {
        if ($packItemsIncluded != 'including') {
            $nbProduct = $this->getCurrentCart()->getProductQuantity($this->getProductWithName($productName)->id, 0, 0);
            if ($productQuantity != $nbProduct['quantity']) {
                throw new RuntimeException(sprintf('Expects %s, got %s instead (excluding items in pack)', $productQuantity, $nbProduct['quantity']));
            }
        } else {
            $nbProduct = $this->getCurrentCart()->getProductQuantity($this->getProductWithName($productName)->id, 0, 0);
            if ($productQuantity != $nbProduct['deep_quantity']) {
                throw new RuntimeException(sprintf('Expects %s, got %s instead (including items in pack)', $productQuantity, $nbProduct['deep_quantity']));
            }
        }
    }

    /**
     * @Then /^the stock quantity of product "(.+)" in my cart should be ([\-\d]+)$/
     */
    public function cartProductStockQuantityShouldBe(string $productName, int $stockQuantity): void
    {
        $this->checkProductWithNameExists($productName);
        $productId = (int) $this->getProductWithName($productName)->id;
        foreach ($this->getCurrentCart()->getProducts(true) as $cartProduct) {
            if ((int) $cartProduct['id_product'] !== $productId) {
                continue;
            }
            if ($stockQuantity !== (int) $cartProduct['stock_quantity']) {
                throw new RuntimeException(sprintf('Expects %d, got %d instead', $stockQuantity, $cartProduct['stock_quantity']));
            }

            return;
        }

        throw new RuntimeException(sprintf('Product "%s" is not in the cart', $productName));
    }

    /**
     * @Then /^the remaining available stock for product "(.+)" should be ([\-\d]+)$/
     */
    public function remainingQuantityOfProductNamedShouldBe($productName, $productQuantity)
    {
        if (!$this->hasProduct($productName)) {
            throw new Exception('Product named "' . $productName . '" doesn\'t exist');
        }
        // Be careful this counts the amount present in the cart as well event if the stock has not been updated yet
        $nbProduct = Product::getQuantity($this->getProductWithName($productName)->id, null, null, $this->getCurrentCart(), null);
        if ($productQuantity != $nbProduct) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $productQuantity, $nbProduct));
        }
    }

    /**
     * @Then /^the available stock for product "(.+)" should be ([\-\d]+)$/
     */
    public function actualQuantityOfProductNamedShouldBe($productName, $productQuantity)
    {
        if (!$this->hasProduct($productName)) {
            throw new Exception('Product named "' . $productName . '" doesn\'t exist');
        }
        $nbProduct = StockAvailable::getQuantityAvailableByProduct($this->getProductWithName($productName)->id, null);
        if ($productQuantity != $nbProduct) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $productQuantity, $nbProduct));
        }
    }

    /**
     * @Then /^the available stock for combination "(.+)" of product "(.+)" should be ([\-\d]+)$/
     */
    public function actualQuantityOfCombinationNamedShouldBe($combinationName, $productName, $combinationQuantity)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $nbProduct = StockAvailable::getQuantityAvailableByProduct($this->getProductWithName($productName)->id, $this->combinations[$productName][$combinationName]->id);
        if ($combinationQuantity != $nbProduct) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $combinationQuantity, $nbProduct));
        }
    }

    /**
     * @Then /^I am not allowed to add (\d+) items of product "(.+)" in my cart$/
     */
    public function iAmNotAbleToAddProductNamedInMyCartWithQuantity($productQuantity, $productName)
    {
        $result = $this->getCurrentCart()->updateQty($productQuantity, $this->getProductWithName($productName)->id);
        if ($result) {
            throw new RuntimeException(sprintf('Expects false, got %s instead', $result));
        }
    }

    protected function createProduct($productName, $price, $productQuantity)
    {
        if ($this->hasProduct($productName)) {
            throw new \Exception('Product named "' . $productName . '" was already added in fixtures');
        }
        $product = new Product();
        $product->price = $price;
        $product->name = $productName;
        $product->quantity = $productQuantity;
        // Use same default tax rules group as products from fixtures to have the same tax rate
        $product->id_tax_rules_group = TaxRulesGroup::getIdByName('US-FL Rate (6%)');
        $product->id_shop_default = (int) Context::getContext()->shop->id;
        $productAdded = $product->add();
        if (!$productAdded) {
            throw new RuntimeException('Could not add product in database');
        }
        StockAvailable::setQuantity((int) $product->id, 0, $product->quantity);

        $this->addProduct($product);

        // Shared Storage
        SharedStorage::getStorage()->set($productName, (int) $this->getProductWithName($productName)->id);

        // Fix issue pack cache is set when adding products.
        Pack::resetStaticCache();
        // Fix issue related to modules hooked on `actionProductSave` and calling `Product::priceCalculation()`
        // leading to cache issues later
        Product::resetStaticCache();
        Cache::clear();
    }

    /**
     * This hook can be used to perform a database cleaning of added objects
     *
     * @AfterScenario
     */
    public function cleanProductFixtures()
    {
        foreach ($this->products as $product) {
            $product->delete();
        }
        $this->products = [];
    }

    /**
     * @Given /^product "(.+)" is out of stock$/
     *
     * @param string $productName
     */
    public function productWithNameIsOutOfStock(string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->quantity = 0;
        $this->getProductWithName($productName)->out_of_stock = 0;
        $this->getProductWithName($productName)->save();
        StockAvailable::setQuantity($this->getProductWithName($productName)->id, 0, 0);
        StockAvailable::setProductOutOfStock((int) $this->getProductWithName($productName)->id, 0);
    }

    /**
     * @Given /^product "(.+)" can no longer be ordered$/
     */
    public function productWithNameCanNoLongerBeOrdered(string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->available_for_order = false;
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^product "(.+)" is no longer active$/
     */
    public function productWithNameIsNoLongerActive(string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->active = false;
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^the product "(.+)" (allows|denies) order if out of stock/
     *
     * @param string $productName
     * @param string $status
     */
    public function productWithNameSetStatusOutOfStockOrders(string $productName, string $status): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        // Update Product
        $this->getProductWithName($productName)->out_of_stock = ($status === 'allows' ? 1 : 0);
        $this->getProductWithName($productName)->save();
        // Update StockAvailable
        StockAvailable::setProductOutOfStock(
            (int) $this->getProductWithName($productName)->id,
            (int) $this->getProductWithName($productName)->out_of_stock
        );
    }

    /**
     * @Given /^the pack "(.+)" decrements (pack only|products in pack only|both packs and products)$/
     *
     * @param string $productName
     * @param string $mode
     */
    public function setProductPackDecrementMode(string $productName, string $mode): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        switch ($mode) {
            case 'pack only':
                $this->getProductWithName($productName)->pack_stock_type = Pack::STOCK_TYPE_PACK_ONLY;
                break;
            case 'products in pack only':
                $this->getProductWithName($productName)->pack_stock_type = Pack::STOCK_TYPE_PRODUCTS_ONLY;
                break;
            case 'both packs and products':
                $this->getProductWithName($productName)->pack_stock_type = Pack::STOCK_TYPE_PACK_BOTH;
                break;
        }
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^product "(.+)" weight is (\d+\.\d+) kg$/
     *
     * @param string $productName
     * @param float $weight
     */
    public function setProductWeight(string $productName, float $weight)
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->weight = $weight;
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^product "(.+)" price is (\d+\.\d+)$/
     *
     * @param string $productName
     * @param float $price
     */
    public function setProductPrice(string $productName, float $price)
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->products[$productName]->price = $price;
        $this->products[$productName]->save();

        Product::flushPriceCache();
        Product::resetStaticCache();
        Cart::resetStaticCache();
    }

    /**
     * @Given /^the product "(.+)" ecotax is (\d+\.\d+)$/
     *
     * @param string $productName
     * @param float $ecotax
     */
    public function setProductEcotax(string $productName, float $ecotax): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->products[$productName]->ecotax = $ecotax;
        $this->products[$productName]->save();

        Product::flushPriceCache();
        Product::resetStaticCache();
    }

    /**
     * @Given /^the ecotax for combination "(.+)" of the product "(.+)" is (\d+\.\d+)$/
     *
     * @param string $combinationName
     * @param string $productName
     * @param float $ecotax
     */
    public function setProductCombinationEcotax(string $combinationName, string $productName, float $ecotax): void
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $this->updateCachedCombination($productName, $combinationName);
        $this->combinations[$productName][$combinationName]->ecotax = $ecotax;
        $this->combinations[$productName][$combinationName]->save();

        Product::flushPriceCache();
        Product::resetStaticCache();
    }

    /**
     * @Given /^the price for combination "(.+)" of the product "(.+)" is (\d+\.\d+)$/
     *
     * @param string $combinationName
     * @param string $productName
     * @param float $price
     */
    public function setProductCombinationPrice(string $combinationName, string $productName, float $price): void
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $this->updateCachedCombination($productName, $combinationName);
        $this->combinations[$productName][$combinationName]->price = $price;
        $this->combinations[$productName][$combinationName]->save();

        Product::flushPriceCache();
        Product::resetStaticCache();
        Cart::resetStaticCache();
    }

    /**
     * @Then /^the ecotax of the product "(.+)" should be (\d+\.\d+)$/
     *
     * @param string $productName
     * @param float $ecotax
     */
    public function productCheckEcotax(string $productName, float $ecotax): void
    {
        $this->checkProductWithNameExists($productName);
        if ((float) $this->products[$productName]->ecotax !== $ecotax) {
            throw new RuntimeException(sprintf('Expects %f, got %f instead', $ecotax, $this->products[$productName]->ecotax));
        }
    }

    /**
     * @Then /^the ecotax for combination "(.+)" of the product "(.+)" should be (\d+\.\d+)$/
     *
     * @param string $combinationName
     * @param string $productName
     * @param float $ecotax
     */
    public function productCombinationCheckEcotax(string $combinationName, string $productName, float $ecotax): void
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);

        if ($this->combinations[$productName][$combinationName]->ecotax !== $ecotax) {
            throw new RuntimeException(sprintf('Expects %f, got %f instead', $ecotax, $this->products[$productName]->ecotax));
        }
    }

    /**
     * @Given /^the product "(.+)" minimal quantity is (\d+)$/
     *
     * @param string $productName
     * @param int $minimalQty
     */
    public function setProductMinimalQuantity(string $productName, int $minimalQty)
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->minimal_quantity = $minimalQty;
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^product "(.+)" can be ordered out of stock$/
     *
     * @param string $productName
     */
    public function productWithNameCanBeOrderedOutOfStock(string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        StockAvailable::setProductOutOfStock($this->getProductWithName($productName)->id, 1);
    }

    /**
     * @Given /^product "(.+)" cannot be ordered out of stock$/
     *
     * @param string $productName
     */
    public function productWithNameCannotBeOrderedOutOfStock(string $productName): void
    {
        if (!$this->hasProduct($productName)) {
            throw new Exception('Product named "' . $productName . '" doesn\'t exist');
        }
        StockAvailable::setProductOutOfStock($this->getProductWithName($productName)->id, 0);
    }

    /**
     * @param string $productName
     */
    public function checkProductWithNameExists(string $productName): void
    {
        $this->checkFixtureExists($this->products, 'Product', $productName);
    }

    /* SPECIFIC PRICE */

    /**
     * @Given /^product "(.+)" has a specific price named "(.+)" with an amount discount of (\d+\.\d+)$/
     */
    public function productWithNameHasASpecificPriceWithAmountDiscount(string $productName, string $specificPriceName, $specificPriceDiscount)
    {
        if (isset($this->specificPrices[$productName][$specificPriceName])) {
            throw new \Exception('Product named "' . $productName . '" has already a specific price named "' . $specificPriceName . '"');
        }
        $specificPrice = new SpecificPrice();
        $specificPrice->id_product = $this->getProductWithName($productName)->id;
        $specificPrice->price = -1;
        $specificPrice->reduction = $specificPriceDiscount;
        $specificPrice->reduction_type = 'amount';
        $specificPrice->from_quantity = 1;
        $specificPrice->from = '0000-00-00 00:00:00';
        $specificPrice->to = '0000-00-00 00:00:00';
        // set required values (no specific rules applied, the price is for everyone)
        $specificPrice->id_shop = 0;
        $specificPrice->id_currency = 0;
        $specificPrice->id_country = 0;
        $specificPrice->id_group = 0;
        $specificPrice->id_customer = 0;
        $specificPrice->add();
        $this->specificPrices[$productName][$specificPriceName] = $specificPrice;
    }

    /**
     * @Given /^product "(.+)" has a specific price named "(.+)" with a discount of (\d+\.\d+) percent$/
     */
    public function productWithNameHasASpecificPriceWithPercentageDiscount(string $productName, string $specificPriceName, float $specificPricePercent)
    {
        if (isset($this->specificPrices[$productName][$specificPriceName])) {
            throw new \Exception('Product named "' . $productName . '" has already a specific price named "' . $specificPriceName . '"');
        }
        $specificPrice = new SpecificPrice();
        $specificPrice->id_product = $this->getProductWithName($productName)->id;
        $specificPrice->price = -1;
        $specificPrice->reduction = $specificPricePercent / 100;
        $specificPrice->reduction_type = 'percentage';
        $specificPrice->reduction_tax = 1;
        $specificPrice->from_quantity = 1;
        $specificPrice->from = '0000-00-00 00:00:00';
        $specificPrice->to = '0000-00-00 00:00:00';
        // set required values (no specific rules applied, the price is for everyone)
        $specificPrice->id_shop = 0;
        $specificPrice->id_currency = 0;
        $specificPrice->id_country = 0;
        $specificPrice->id_group = 0;
        $specificPrice->id_customer = 0;
        $specificPrice->add();
        $this->specificPrices[$productName][$specificPriceName] = $specificPrice;
    }

    /**
     * @Then product :productName should have specific price :specificPriceName with following settings:
     */
    public function assertSpecificPriceSettings(string $productName, string $specificPriceName, TableNode $table)
    {
        $specificPrice = $this->specificPrices[$productName][$specificPriceName];
        $databaseSpecificPrice = new SpecificPrice($specificPrice->id);
        // Check that it is still in database
        if ($databaseSpecificPrice->id != $specificPrice->id) {
            throw new RuntimeException(sprintf(
                'Could not find Specific price %s in database',
                $specificPriceName
            ));
        }
        $expectedSpecificPriceData = $table->getRowsHash();

        foreach ($expectedSpecificPriceData as $fieldName => $expectedValue) {
            $databaseValue = $databaseSpecificPrice->$fieldName;
            if ($databaseValue != $expectedValue) {
                throw new RuntimeException(sprintf(
                    'Specific price field %s has value %s but expected %s',
                    $fieldName,
                    $databaseValue,
                    $expectedValue
                ));
            }
        }
    }

    /**
     * This hook can be used to perform a database cleaning of added objects
     *
     * @AfterScenario
     */
    public function cleanSpecificPriceFixtures()
    {
        foreach ($this->specificPrices as $productName => $specificPrices) {
            foreach ($specificPrices as $specificPriceName => $specificPrice) {
                $specificPrice->delete();
            }
        }
        $this->specificPrices = [];
    }

    /**
     * @param string $productName
     * @param string $specificPriceName
     */
    public function checkSpecificPriceWithNameExists(string $productName, string $specificPriceName): void
    {
        $this->checkFixtureExists($this->specificPrices[$productName], 'SpecificPrice', $specificPriceName);
    }

    /**
     * @When /^product "(.+)" has following tax rule group id: (\d+)$/
     */
    public function setProductTaxRuleGroupId(string $productName, int $taxRuleGroupId): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->id_tax_rules_group = $taxRuleGroupId;
        $this->getProductWithName($productName)->save();
    }

    /* COMBINATION */

    /**
     * @Given /^product "(.+)" has a combination named "(.+)" with (.*) items in stock$/
     */
    public function productWithNameHasACombinationWithNameAndQuantity(string $productName, string $combinationName, $combinationQuantity): void
    {
        if (isset($this->combinations[$productName][$combinationName])) {
            throw new \Exception('Product named "' . $productName . '" has already a combination named "' . $combinationName . '"');
        }
        $combination = new Combination();
        $combination->reference = $combinationName;
        $combination->id_product = $this->getProductWithName($productName)->id;
        $combination->add();

        StockAvailable::setQuantity((int) $this->getProductWithName($productName)->id, $combination->id, $combinationQuantity);

        $this->combinations[$productName][$combinationName] = $combination;
    }

    /**
     * @Given /^the combination "(.+)" of the product "(.+)" has a minimal quantity of (\d+)$/
     *
     * @param string $combinationName
     * @param string $productName
     * @param int $minimalQty
     */
    public function setProductCombinationMinimalQuantity(string $combinationName, string $productName, int $minimalQty)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $this->updateCachedCombination($productName, $combinationName);
        $this->combinations[$productName][$combinationName]->minimal_quantity = $minimalQty;
        $this->combinations[$productName][$combinationName]->save();
    }

    /**
     * This step was created when CQRS commands did not exist for product It shouldn't be used unless you want to force
     * creating combinations in a "legacy way" and make sure they are consistent with the usage of new commands.
     *
     * @Given /^product "(.+)" has combinations with following details:$/
     */
    public function productWithNameHasCombinationsWithFollowingDetails($productName, TableNode $table)
    {
        $this->checkProductWithNameExists($productName);
        Product::resetStaticCache();
        $productId = (int) $this->getProductWithName($productName)->id;
        $combinationsList = $table->getColumnsHash();

        $combinationDetails = [];
        foreach ($combinationsList as $combination) {
            $combinationDetails[] = new CombinationDetails(
                $combination['reference'],
                (int) $combination['quantity'],
                explode(';', $combination['attributes']),
                isset($combination['price']) ? (float) $combination['price'] : null
            );
        }

        $combinations = ProductCombinationFactory::makeCombinations($productId, $combinationDetails);

        foreach ($combinations as $combination) {
            $this->combinations[$productName][$combination->reference] = $combination;
        }
    }

    /**
     * @Then /^the remaining available stock for combination "(.+)" of product "(.+)" should be ([\-\d]+)$/
     */
    public function remainingQuantityOfCombinationNamedForProductNamedShouldBe($combinationName, $productName, $combinationQuantity)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $nbProduct = Product::getQuantity($this->getProductWithName($productName)->id, $this->combinations[$productName][$combinationName]->id, null, $this->getCurrentCart(), null);
        if ($combinationQuantity != $nbProduct) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $combinationQuantity, $nbProduct));
        }
    }

    /**
     * @When /^I add (\d+) items of combination "(.+)" of product "(.+)"$/
     */
    public function iAddCombinationNamedOfProductNamedInMyCartWithQuantity($combinationQuantity, $combinationName, $productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $result = $this->getCurrentCart()->updateQty($combinationQuantity, $this->getProductWithName($productName)->id, $this->combinations[$productName][$combinationName]->id);
        if (!$result) {
            throw new RuntimeException(sprintf('Expects true, got %s instead', $result));
        }
    }

    /**
     * @Then /^I am not able to add (\d+) items of combination "(.+)" of product "(.+)" in my cart$/
     */
    public function iAmNotAbleToAddPCombinationNamedOfroductNamedInMyCartWithQuantity($combinationQuantity, $combinationName, $productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $result = $this->getCurrentCart()->updateQty($combinationQuantity, $this->getProductWithName($productName)->id, $this->combinations[$productName][$combinationName]->id);
        if ($result) {
            throw new RuntimeException(sprintf('Expects false, got %s instead', $result));
        }
    }

    /**
     * @Then /^I should have (\d+) items of combination "(.+)" of product "(.+)" in my cart$/
     */
    public function quantityOfCombinationNamedOfProductNamedInMyCartShouldBe($combinationQuantity, $combinationName, $productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCombinationWithNameExists($productName, $combinationName);
        $nbProduct = $this->getCurrentCart()->getProductQuantity($this->getProductWithName($productName)->id, $this->combinations[$productName][$combinationName]->id, 0);
        if ($combinationQuantity != $nbProduct['quantity']) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $combinationQuantity, $nbProduct['quantity']));
        }
    }

    /**
     * This hook can be used to perform a database cleaning of added objects
     *
     * @AfterScenario
     */
    public function cleanCombinationFixtures()
    {
        foreach ($this->combinations as $productName => $combinations) {
            foreach ($combinations as $combinationName => $combination) {
                $combination->delete();
            }
        }
        $this->combinations = [];
    }

    /**
     * @param string $productName
     * @param string $combinationName
     */
    public function checkCombinationWithNameExists(string $productName, string $combinationName): void
    {
        $this->checkFixtureExists($this->combinations[$productName], 'Combination', $combinationName);
    }

    /* CUSTOMIZATION */

    /**
     * @Given /^product "(.+)" has a customization field named "(.+)"$/
     */
    public function productWithNameHasACustomizationWithName(string $productName, string $customizationFieldName): void
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->customizable = 1;
        $this->getProductWithName($productName)->save();

        $customizationField = new CustomizationField();
        $customizationField->id_product = $this->getProductWithName($productName)->id;
        $customizationField->type = 1; // text field
        $customizationField->required = true;
        $customizationField->name = [
            (int) Configuration::get('PS_LANG_DEFAULT') => $customizationFieldName,
        ];
        $customizationField->add();
        $this->customizationFields[$productName][$customizationFieldName] = $customizationField;
    }

    /**
     * @Then /^the remaining available stock for customization "(.*)" of product "(.*)" should be (.*)$/
     */
    public function remainingQuantityOfCustomizationNamedForProductNamedShouldBe(string $customizationFieldName, string $productName, $customizationQuantity): void
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCustomizationWithNameExists($productName, $customizationFieldName);
        $nbProduct = Product::getQuantity($this->getProductWithName($productName)->id, null, null, $this->getCurrentCart(), $this->customizationsInCart[$productName]->id);
        if ($customizationQuantity != $nbProduct) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $customizationQuantity, $nbProduct));
        }
    }

    /**
     * @When /^I add (\d+) items of customization "(.+)" of product "(.+)"$/
     */
    public function iAddCustomizationNamedOfProductNamedInMyCartWithQuantity(int $customizationFieldQuantity, string $customizationFieldName, string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        $this->addCustomizationInCurrentCartForProductNamedIfNotExist($productName);
        $result = $this->getCurrentCart()->updateQty($customizationFieldQuantity, $this->getProductWithName($productName)->id, null, $this->customizationsInCart[$productName]->id);
        if (!$result) {
            throw new RuntimeException(sprintf('Expects true, got %s instead', $result));
        }
    }

    /**
     * @When /^I add (\d+) items of a new customization of product "(.+)"$/
     */
    public function iAddItemsOfANewCustomizationOfProduct(int $quantity, string $productName): void
    {
        $this->checkProductWithNameExists($productName);
        if (isset($this->customizationsInCart[$productName])) {
            $this->previousCustomizationsInCart[] = $this->customizationsInCart[$productName];
            unset($this->customizationsInCart[$productName]);
        }
        $this->addCustomizationInCurrentCartForProductNamedIfNotExist($productName);
        $result = $this->getCurrentCart()->updateQty($quantity, $this->getProductWithName($productName)->id, null, $this->customizationsInCart[$productName]->id);
        if (!$result) {
            throw new RuntimeException(sprintf('Expects true, got %s instead', $result));
        }
    }

    /**
     * @Then /^the line of product "(.+)" with quantity (\d+) in my cart should have a reduction of (\d+(?:\.\d+)?)$/
     */
    public function theLineOfProductWithQuantityShouldHaveAReductionOf(string $productName, int $quantity, string $expectedReduction): void
    {
        $this->checkProductWithNameExists($productName);
        $productId = (int) $this->getProductWithName($productName)->id;
        foreach ($this->getCurrentCart()->getProducts(true) as $line) {
            if ((int) $line['id_product'] === $productId && (int) $line['cart_quantity'] === $quantity) {
                $reduction = round((float) $line['reduction'], 2);
                if ($reduction !== round((float) $expectedReduction, 2)) {
                    throw new RuntimeException(sprintf('Expects a reduction of %s, got %s instead', $expectedReduction, $reduction));
                }

                return;
            }
        }

        throw new RuntimeException(sprintf('No line of product "%s" with quantity %d in the cart', $productName, $quantity));
    }

    /**
     * @Then /^I am not able to add (\d+) items of customization "(.+)" of product "(.+)" to my cart$/
     */
    public function iAmNotAbleToAddPCustomizationNamedOfroductNamedInMyCartWithQuantity(int $customizationFieldQuantity, string $customizationFieldName, string $productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCustomizationWithNameExists($productName, $customizationFieldName);
        $this->addCustomizationInCurrentCartForProductNamedIfNotExist($productName);
        $result = $this->getCurrentCart()->updateQty($customizationFieldQuantity, $this->getProductWithName($productName)->id, null, $this->customizationFields[$productName][$customizationFieldName]->id);
        if ($result) {
            throw new RuntimeException(sprintf('Expects false, got %s instead', $result));
        }
    }

    /**
     * @Then /^I should have (\d+) items of customization "(.+)" of product "(.+)" in my cart$/
     */
    public function quantityOfCustomizationNamedOfProductNamedInMyCartShouldBe(int $customizationFieldQuantity, string $customizationFieldName, string $productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->checkCustomizationWithNameExists($productName, $customizationFieldName);
        $nbProduct = $this->getCurrentCart()->getProductQuantity($this->getProductWithName($productName)->id, 0, $this->customizationsInCart[$productName]->id);
        if ($customizationFieldQuantity != $nbProduct['quantity']) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $customizationFieldQuantity, $nbProduct['quantity']));
        }
    }

    protected function addCustomizationInCurrentCartForProductNamedIfNotExist(string $productName)
    {
        if (isset($this->customizationsInCart[$productName])) {
            return;
        }

        $customization = new Customization();
        $customization->id_product = $this->getProductWithName($productName)->id;
        $customization->id_product_attribute = 0;
        $customization->id_address_delivery = 0;
        $customization->quantity = 0;
        $customization->quantity_refunded = 0;
        $customization->quantity_returned = 0;
        $customization->in_cart = false;
        $customization->id_cart = $this->getCurrentCart()->id;
        $customization->add();

        $this->customizationsInCart[$productName] = $customization;
    }

    /**
     * This hook can be used to perform a database cleaning of added objects
     *
     * @AfterScenario
     */
    public function cleanCustomizationFixtures(): void
    {
        foreach ($this->customizationFields as $productName => $customizationFields) {
            foreach ($customizationFields as $customizationFieldName => $customizationField) {
                $customizationField->delete();
            }
        }
        $this->customizationFields = [];

        foreach ($this->customizationsInCart as $productName => $customization) {
            $customization->delete();
        }
        $this->customizationsInCart = [];

        foreach ($this->previousCustomizationsInCart as $customization) {
            $customization->delete();
        }
        $this->previousCustomizationsInCart = [];
    }

    /**
     * @param string $productName
     * @param string $customizationFieldName
     */
    public function checkCustomizationWithNameExists(string $productName, string $customizationFieldName): void
    {
        $this->checkFixtureExists($this->customizationFields[$productName], 'Customization field', $customizationFieldName);
    }

    /**
     * @param string $productName
     */
    public function checkCustomizationIsInCart(string $productName): void
    {
        $this->checkFixtureExists($this->customizationsInCart, 'Customization for product named ' . $productName, $productName);
    }

    /* PACK */

    /**
     * @Given /^product "(.+)" is a pack containing (\d+) items of product "(.+)"$/
     */
    public function productWithNameIsAPackContainingQuantityOfProductNamed($packName, $containedQuantity, $containedProductName)
    {
        $this->checkProductWithNameExists($packName);
        $this->checkProductWithNameExists($containedProductName);
        Pack::addItem(
            $this->products[$packName]->id,
            $this->products[$containedProductName]->id,
            $containedQuantity
        );
        // Update cached instance since the product is now a Pack
        $this->updateCachedProduct($packName);
        Pack::resetStaticCache();
    }

    /**
     * @Then /^pack "(.+)" has (enough stock|not enough stock) for an order of (\d+) items$/
     */
    public function packWithNameIsInStockForQuantity($packName, $enoughStock, $packQuantity)
    {
        $this->checkProductWithNameExists($packName);
        $result = Pack::isInStock($this->products[$packName]->id, $packQuantity);
        switch ($enoughStock) {
            case 'enough stock':
                $expected = true;
                break;
            case 'not enough stock':
                $expected = false;
                break;
            default:
                throw new \Exception('Unknown stock status: ' . $enoughStock);
        }
        if ($result !== $expected) {
            throw new RuntimeException(sprintf('Expects %s, got %s instead', $enoughStock, $result ? 'enough stock' : 'not enough stock'));
        }
    }

    /**
     * @Then /^product "(.+)" is considered as a pack$/
     */
    public function productIsConsideredAsAPack($productName)
    {
        $this->checkProductWithNameExists($productName);
        if (!Pack::isPack($this->getProductWithName($productName)->id)) {
            throw new RuntimeException(sprintf('Expects %s to be considered as a pack, it is not', $productName));
        }
    }

    /**
     * @Given /^product "(.+)" is virtual$/
     */
    public function productWithNameProductIsVirtual($productName)
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->getProductWithName($productName)->is_virtual = true;
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Given /^product "(.+?)" is in category "(.+?)"$/
     */
    public function productWithNameProductInInCategory($productName, $categoryName)
    {
        $this->checkProductWithNameExists($productName);
        $this->updateCachedProduct($productName);
        $this->categoryFeatureContext->checkCategoryWithNameExists($categoryName);

        $category = $this->categoryFeatureContext->getCategoryWithName($categoryName);

        $this->getProductWithName($productName)->id_category_default = $category->id_category;
        $this->getProductWithName($productName)->addToCategories([$category->id]);
        $this->getProductWithName($productName)->save();
    }

    /**
     * @Then The price of each product :productName after reduction should be :priceWithReduction
     */
    public function productPriceAfterReduction($productName, $priceWithReduction)
    {
        $this->checkProductWithNameExists($productName);
        $productPricesList = $this->getCurrentCart()->getProducts(true);

        foreach ($productPricesList as $productPrices) {
            if ($this->getProductWithName($productName)->id == $productPrices['id_product'] && $productPrices['price_with_reduction'] != $priceWithReduction) {
                throw new RuntimeException(sprintf('Expects %s, got %s instead', $priceWithReduction, $productPrices['price_with_reduction']));
            }
        }
    }

    /**
     * @BeforeFeature @reset-product-price-cache
     *
     * Clear Product prices cache at each step in order to get fresh data
     */
    public static function clearProductPrices()
    {
        Product::flushPriceCache();
    }
}

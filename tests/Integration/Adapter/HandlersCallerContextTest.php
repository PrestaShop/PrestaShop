<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter;

use Cart;
use CartRule;
use Configuration;
use Context;
use Currency;
use Order;
use PrestaShop\PrestaShop\Adapter\ContextStateManager;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Cart\Command\AddCartRuleToCartCommand;
use PrestaShop\PrestaShop\Core\Domain\Cart\Command\RemoveProductFromCartCommand;
use PrestaShop\PrestaShop\Core\Domain\Cart\Command\UpdateProductQuantityInCartCommand;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartForOrderCreation;
use PrestaShop\PrestaShop\Core\Domain\CartRule\Exception\CartRuleValidityException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetCustomerCarts;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\AddCartRuleToOrderCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\DeleteCartRuleFromOrderCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\DuplicateOrderCartCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\UpdateOrderShippingDetailsCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Command\UpdateOrderStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Order\OrderDiscountType;
use PrestaShop\PrestaShop\Core\Domain\Order\Product\Command\AddProductToOrderCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Product\Command\DeleteProductFromOrderCommand;
use PrestaShop\PrestaShop\Core\Domain\Order\Product\Command\UpdateProductInOrderCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Query\SearchProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Integration\Utility\ContextMockerTrait;
use Tests\Resources\DatabaseDump;
use Throwable;

class HandlersCallerContextTest extends KernelTestCase
{
    use ContextMockerTrait;

    private const UNKNOWN_ID = 9999;
    private const CUSTOMER_ID = 1;
    private const CARRIER_ID = 2;
    private const MAIL_METHOD_DISABLED = 3;

    private CommandBusInterface $commandBus;
    private CommandBusInterface $queryBus;
    private ContextStateManager $contextStateManager;
    private Currency $callerCurrency;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        Context::getContext()->container = self::getContainer();
        $GLOBALS['kernel'] = self::$kernel;
        $this->commandBus = self::getContainer()->get('prestashop.core.command_bus');
        $this->queryBus = self::getContainer()->get('prestashop.core.query_bus');
        $this->contextStateManager = self::getContainer()->get(ContextStateManager::class);

        Configuration::set('PS_MAIL_METHOD', self::MAIL_METHOD_DISABLED);
        $this->callerCurrency = new Currency(Currency::getDefaultCurrencyId());
        $this->setCallerContext();
    }

    protected function tearDown(): void
    {
        Configuration::loadConfiguration();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        DatabaseDump::restoreAllTables();
        static::resetContext();

        parent::tearDownAfterClass();
    }

    public function testOrderIsInvoicedAfterItsShippingDetailsAreUpdated(): void
    {
        $orderId = 4;

        $this->updateShippingDetails($orderId);
        $this->commandBus->handle(new UpdateOrderStatusCommand($orderId, (int) Configuration::get('PS_OS_PREPARATION')));

        $this->assertGreaterThan(0, (int) (new Order($orderId))->invoice_number);
    }

    public function testUpdateProductInUnknownOrder(): void
    {
        $this->assertCallerContextIsKeptOnException(
            fn () => $this->commandBus->handle(new UpdateProductInOrderCommand(self::UNKNOWN_ID, 1, '10', '10', 1)),
            OrderNotFoundException::class
        );
    }

    public function testSearchProductsOfUnknownOrder(): void
    {
        $this->assertCallerContextIsKeptOnException(
            fn () => $this->queryBus->handle(new SearchProducts('mug', 10, $this->callerCurrency->iso_code, self::UNKNOWN_ID)),
            OrderNotFoundException::class
        );
    }

    public function testUpdateOrderShippingDetails(): void
    {
        $this->updateShippingDetails(2);
        $this->assertCallerContext();
    }

    public function testAddProductToOrder(): void
    {
        $this->commandBus->handle(AddProductToOrderCommand::withNewInvoice(2, 1, 2, '10', '10', 1));
        $this->assertCallerContext();
    }

    public function testDeleteProductFromOrder(): void
    {
        $orderDetails = (new Order(1))->getProductsDetail();

        $this->commandBus->handle(new DeleteProductFromOrderCommand(1, (int) $orderDetails[0]['id_order_detail']));
        $this->assertCallerContext();
    }

    public function testAddAndDeleteCartRuleOfOrder(): void
    {
        $this->commandBus->handle(new AddCartRuleToOrderCommand(3, 'Discount', OrderDiscountType::DISCOUNT_PERCENT, '10'));
        $this->assertCallerContext();

        $orderCartRules = (new Order(3))->getCartRules();
        $this->setCallerContext();
        $this->commandBus->handle(new DeleteCartRuleFromOrderCommand(3, (int) $orderCartRules[0]['id_order_cart_rule']));
        $this->assertCallerContext();
    }

    public function testDuplicateOrderCart(): void
    {
        $this->duplicateOrderCart();
        $this->assertCallerContext();
    }

    public function testAddCartRuleToCart(): void
    {
        $cartId = $this->duplicateOrderCart();
        $cartRule = new CartRule();
        $cartRule->name = [(int) Configuration::get('PS_LANG_DEFAULT') => 'Discount'];
        $cartRule->code = 'CALLERCONTEXT';
        $cartRule->reduction_percent = 10;
        $cartRule->quantity = 10;
        $cartRule->quantity_per_user = 10;
        $cartRule->date_from = date('Y-m-d H:i:s', strtotime('-1 day'));
        $cartRule->date_to = date('Y-m-d H:i:s', strtotime('+1 day'));
        $cartRule->add();

        $this->setCallerContext();
        $this->commandBus->handle(new AddCartRuleToCartCommand($cartId, (int) $cartRule->id));
        $this->assertCallerContext();

        $this->assertCallerContextIsKeptOnException(
            fn () => $this->commandBus->handle(new AddCartRuleToCartCommand($cartId, (int) $cartRule->id)),
            CartRuleValidityException::class
        );
    }

    public function testUpdateAndRemoveProductOfCart(): void
    {
        $cartId = $this->duplicateOrderCart();
        $this->setCallerContext();
        $product = (new Cart($cartId))->getProducts()[0];
        $productId = (int) $product['id_product'];
        $combinationId = (int) $product['id_product_attribute'];

        $this->commandBus->handle(new UpdateProductQuantityInCartCommand($cartId, $productId, 3, $combinationId));
        $this->assertCallerContext();

        $this->setCallerContext();
        $this->commandBus->handle(new RemoveProductFromCartCommand($cartId, $productId, $combinationId));
        $this->assertCallerContext();
    }

    public function testGetCartForOrderCreation(): void
    {
        $cartId = $this->duplicateOrderCart();

        $this->setCallerContext();
        $this->queryBus->handle(new GetCartForOrderCreation($cartId));
        $this->assertCallerContext();
    }

    public function testGetCustomerCarts(): void
    {
        $this->duplicateOrderCart();

        $this->setCallerContext();
        $this->assertNotEmpty($this->queryBus->handle(new GetCustomerCarts(self::CUSTOMER_ID)));
        $this->assertCallerContext();
    }

    public function testSearchProducts(): void
    {
        $this->queryBus->handle(new SearchProducts('mug', 10, $this->callerCurrency->iso_code));
        $this->assertCallerContext();
    }

    private function setCallerContext(): void
    {
        Context::getContext()->currency = null;
        $this->contextStateManager->setCurrency($this->callerCurrency);
    }

    private function assertCallerContext(): void
    {
        $this->assertSame($this->callerCurrency, Context::getContext()->currency);
        $this->assertCount(1, $this->contextStateManager->getContextFieldsStack());
    }

    private function assertCallerContextIsKeptOnException(callable $dispatch, string $exceptionClass): void
    {
        $thrown = null;
        try {
            $dispatch();
        } catch (Throwable $thrown) {
        }

        $this->assertInstanceOf($exceptionClass, $thrown);
        $this->assertCallerContext();
    }

    private function updateShippingDetails(int $orderId): void
    {
        $orderCarrierId = (int) (new Order($orderId))->getIdOrderCarrier();

        $this->commandBus->handle(new UpdateOrderShippingDetailsCommand($orderId, $orderCarrierId, self::CARRIER_ID));
    }

    private function duplicateOrderCart(): int
    {
        return $this->commandBus->handle(new DuplicateOrderCartCommand(5))->getValue();
    }
}

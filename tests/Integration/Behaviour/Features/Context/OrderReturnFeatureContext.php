<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context;

use Behat\Gherkin\Node\TableNode;
use Configuration;
use Order;
use OrderReturn;
use OrderReturnState;
use PrestaShopDatabaseException;
use PrestaShopException;
use RuntimeException;

class OrderReturnFeatureContext extends AbstractPrestaShopFeatureContext
{
    /**
     * @When I add order return state :orderReturnStateReference
     *
     * @param string $orderReturnStateReference
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function createOrderReturnState(string $orderReturnStateReference): void
    {
        $orderReturnState = new OrderReturnState(null, (int) Configuration::get('PS_LANG_DEFAULT'));
        $orderReturnState->name = 'New order return state';
        $orderReturnState->add();
        SharedStorage::getStorage()->set($orderReturnStateReference, (int) $orderReturnState->id);
    }

    /**
     * @When I add cancelling order return state :orderReturnStateReference
     */
    public function createCancellingOrderReturnState(string $orderReturnStateReference): void
    {
        $orderReturnState = new OrderReturnState(null, (int) Configuration::get('PS_LANG_DEFAULT'));
        $orderReturnState->name = 'New cancelling order return state';
        $orderReturnState->is_cancelling_return = true;
        $orderReturnState->add();
        SharedStorage::getStorage()->set($orderReturnStateReference, (int) $orderReturnState->id);
    }

    /**
     * @Then the returned quantity of product with reference :productReference in order :orderReference should be :expectedQuantity
     */
    public function assertReturnedQuantity(string $productReference, string $orderReference, int $expectedQuantity): void
    {
        $order = new Order((int) SharedStorage::getStorage()->get($orderReference));
        $products = $order->getProducts();
        OrderReturn::addReturnedQuantity($products, (int) $order->id);

        foreach ($products as $product) {
            if ($product['product_reference'] !== $productReference) {
                continue;
            }
            if ((int) $product['qty_returned'] !== $expectedQuantity) {
                throw new RuntimeException(sprintf(
                    'Expected returned quantity %d for product "%s", got %d.',
                    $expectedQuantity,
                    $productReference,
                    (int) $product['qty_returned']
                ));
            }

            return;
        }

        throw new RuntimeException(sprintf('No product with reference "%s" found in order "%s".', $productReference, $orderReference));
    }

    /**
     * @When I add order return :orderReturnReference from order :orderReference
     *
     * @param string $orderReturnReference
     * @param string $orderReference
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function createOrderReturn(string $orderReturnReference, string $orderReference): void
    {
        $orderId = SharedStorage::getStorage()->get($orderReference);
        $order = new Order($orderId);
        $orderReturn = new OrderReturn();
        $orderReturn->id_customer = (int) $order->id_customer;
        $orderReturn->id_order = $order->id;
        $orderReturn->question = 'Why?';
        $orderReturn->state = 1;
        $orderReturn->add();
        $orderDetailIds = $quantities = [];
        foreach ($order->getProducts() as $product) {
            $orderDetailIds[] = $product['id_order_detail'];
            $quantities[] = $product['product_quantity'];
        }
        $orderReturn->addReturnDetail($orderDetailIds, $quantities);
        SharedStorage::getStorage()->set($orderReturnReference, $orderReturn->id);
    }

    /**
     * @When I add order return :orderReturnReference from order :orderReference with the following products:
     */
    public function createOrderReturnWithProducts(string $orderReturnReference, string $orderReference, TableNode $table): void
    {
        $order = new Order((int) SharedStorage::getStorage()->get($orderReference));
        $orderDetailIdsByReference = array_column($order->getProducts(), 'id_order_detail', 'product_reference');

        $orderReturn = new OrderReturn();
        $orderReturn->id_customer = (int) $order->id_customer;
        $orderReturn->id_order = $order->id;
        $orderReturn->question = 'Why?';
        $orderReturn->state = 1;
        $orderReturn->add();
        $orderDetailIds = $quantities = [];
        foreach ($table->getColumnsHash() as $row) {
            $orderDetailIds[] = (int) $orderDetailIdsByReference[$row['reference']];
            $quantities[] = (int) $row['quantity'];
        }
        $orderReturn->addReturnDetail($orderDetailIds, $quantities);
        SharedStorage::getStorage()->set($orderReturnReference, $orderReturn->id);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

use Tests\Integration\Adapter\Cart\QueryHandler\GetCartProductsTotalForViewingHandlerTest;

final class Cartgridcarrier extends CarrierModule
{
    public function __construct()
    {
        $this->name = 'cartgridcarrier';
        $this->tab = 'shipping_logistics';
        $this->version = '1.0.0';
        $this->author = 'PrestaShop';
        parent::__construct();
        $this->displayName = 'Cart grid test carrier';
        $this->description = 'Counts deterministic local shipping quotes for integration tests.';
    }

    public function getOrderShippingCost(mixed $cart, mixed $shipping_cost): float
    {
        ++GetCartProductsTotalForViewingHandlerTest::$carrierCalls;

        return 7.5;
    }

    public function getOrderShippingCostExternal(mixed $cart): float
    {
        return $this->getOrderShippingCost($cart, 0);
    }
}

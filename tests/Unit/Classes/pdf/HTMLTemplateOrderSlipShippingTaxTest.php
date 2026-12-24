<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Classes\pdf;

use HTMLTemplateOrderSlip;
use Order;
use OrderSlip;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class HTMLTemplateOrderSlipShippingTaxTest extends TestCase
{
    public function testShippingTaxLineUsesTheAmountsStoredOnTheSlip(): void
    {
        // 6.99 tax included at 20% is stored as 5.83 tax excluded, so 1.16 of tax,
        // while 6.99 / 1.2 = 5.825 would give 1.165, printed 1.17
        $breakdown = $this->createTemplate(20.0, 5.83, 6.99)->getShippingTaxesBreakdown();

        $this->assertCount(1, $breakdown);
        $this->assertSame(20.0, $breakdown[0]['rate']);
        $this->assertSame(5.83, $breakdown[0]['total_tax_excl']);
        $this->assertEqualsWithDelta(1.16, $breakdown[0]['total_amount'], 0.000001);
    }

    public function testNoShippingTaxLineWhenTheSlipRefundsNoShipping(): void
    {
        $this->assertSame([], $this->createTemplate(20.0, 0.0, 0.0)->getShippingTaxesBreakdown());
    }

    private function createTemplate(float $carrierTaxRate, float $shippingTaxExcl, float $shippingTaxIncl): HTMLTemplateOrderSlip
    {
        // The constructors read the database and the configuration, which a unit test does not boot
        $order = (new ReflectionClass(Order::class))->newInstanceWithoutConstructor();
        $order->carrier_tax_rate = $carrierTaxRate;

        $orderSlip = (new ReflectionClass(OrderSlip::class))->newInstanceWithoutConstructor();
        $orderSlip->total_shipping_tax_excl = $shippingTaxExcl;
        $orderSlip->total_shipping_tax_incl = $shippingTaxIncl;
        $orderSlip->shipping_cost_amount = $shippingTaxIncl;

        $template = (new ReflectionClass(HTMLTemplateOrderSlip::class))->newInstanceWithoutConstructor();
        $template->order = $order;
        $template->order_slip = $orderSlip;

        return $template;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\pdf;

use Cache;
use Configuration;
use Context;
use Currency;
use Db;
use HTMLTemplateOrderSlip;
use OrderSlip;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Core\Domain\Order\VoucherRefundType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tax;

class HTMLTemplateOrderSlipTest extends KernelTestCase
{
    private const ORDER_ID = 1;

    /** @var array<string, int> */
    private array $taxIds = [];

    private ?Currency $currency = null;

    protected function setUp(): void
    {
        parent::setUp();
        // The templates format prices with the locale of the container
        self::bootKernel();
        global $kernel;
        $kernel = self::$kernel;

        Db::getInstance()->execute('START TRANSACTION');
        Cache::clean('*');
        $this->currency = Context::getContext()->currency;
        Context::getContext()->currency = Currency::getDefaultCurrency();
    }

    protected function tearDown(): void
    {
        Context::getContext()->currency = $this->currency;
        Db::getInstance()->execute('ROLLBACK');
        Cache::clean('*');
        parent::tearDown();
    }

    /**
     * @param array<int, array<string, mixed>> $lines Order lines, with the refunded amounts if any
     * @param array{0: float, 1: float} $discount Order discounts, tax included and excluded
     * @param array{0: float, 1: float} $shipping Refunded shipping, tax included and excluded
     * @param array<string, float> $expected Product tax by rate
     */
    #[DataProvider('provideCreditSlips')]
    public function testProductTaxLine(
        array $lines,
        array $discount,
        bool $freeShipping,
        array $shipping,
        int $refundType,
        array $expected
    ): void {
        $template = $this->createTemplate($lines, $discount, $freeShipping, $shipping, $refundType);
        self::assertNotSame('', $template->getContent());

        $actual = [];
        foreach ($template->getProductTaxesBreakdown() as $rate => $line) {
            $actual[(string) $rate] = round((float) $line['total_amount'], 2);
        }
        self::assertEquals($expected, $actual);

        if ($refundType === VoucherRefundType::PRODUCT_PRICES_EXCLUDING_VOUCHER_REFUND) {
            return;
        }

        // The lines add up to the tax of the products listed on the slip
        $sum = array_sum($actual);
        foreach ($template->order_slip->getEcoTaxTaxesBreakdown() as $line) {
            $sum += $line['ecotax_tax_incl'] - $line['ecotax_tax_excl'];
        }
        self::assertEqualsWithDelta(
            $template->order->total_products_wt - $template->order->total_products,
            $sum,
            0.001
        );
    }

    public static function provideCreditSlips(): iterable
    {
        $fifty = ['price' => [50.0, 41.67], 'rates' => ['20']];
        $small = ['price' => [22.99, 19.16], 'rates' => ['20']];
        $none = [0.0, 0.0];
        $productPrices = VoucherRefundType::PRODUCT_PRICES_REFUND;

        yield 'one of two products, order with a percentage discount' => [
            [$fifty + ['refund' => [45.0, 37.5]], $fifty], [10.0, 8.33], false, $none, $productPrices, ['20.000' => 7.5],
        ];
        yield 'one of two products, order with a voucher and free shipping' => [
            [$small + ['refund' => [22.99, 19.16]], $fifty], [22.0, 18.33], true, $none, $productPrices, ['20.000' => 3.83],
        ];
        yield 'product and shipping, order with free shipping' => [
            [$small + ['refund' => [22.99, 19.16]], $fifty], [6.0, 5.0], true, [6.0, 5.0],
            VoucherRefundType::SPECIFIC_AMOUNT_REFUND, ['20.000' => 3.83],
        ];
        yield 'shipping only, order with a voucher' => [
            [['price' => [20.0, 18.96], 'rates' => ['5.5']]], [4.0, 3.79], false, [8.29, 6.91],
            VoucherRefundType::SPECIFIC_AMOUNT_REFUND, ['5.500' => 0.0],
        ];
        yield 'products with different rates' => [
            [$small + ['refund' => [22.99, 19.16]], ['price' => [20.0, 18.96], 'rates' => ['5.5'], 'refund' => [20.0, 18.96]]],
            [10.0, 8.33], false, $none, $productPrices, ['20.000' => 3.83, '5.500' => 1.04],
        ];
        yield 'product with two taxes' => [
            [['price' => [114.98, 100.0], 'rates' => ['9.975', '5'], 'refund' => [114.98, 100.0]]],
            [10.0, 8.7], false, $none, $productPrices, ['5.000' => 5.0, '9.975' => 9.98],
        ];
        yield 'product with ecotax' => [
            [$fifty + ['refund' => [50.0, 41.67], 'ecotax' => 1.0], $fifty],
            [10.0, 8.33], false, $none, $productPrices, ['20.000' => 8.13],
        ];
        yield 'vouchers deducted from the refund' => [
            [$fifty + ['refund' => [50.0, 41.67]], $fifty + ['refund' => [50.0, 41.67]]], [10.0, 8.33], false, $none,
            VoucherRefundType::PRODUCT_PRICES_EXCLUDING_VOUCHER_REFUND, ['20.000' => 14.99],
        ];
    }

    private function createTemplate(
        array $lines,
        array $discount,
        bool $freeShipping,
        array $shipping,
        int $refundType
    ): HTMLTemplateOrderSlip {
        $db = Db::getInstance();
        $order = 'id_order = ' . self::ORDER_ID;
        $detailIds = array_column(
            $db->executeS('SELECT id_order_detail FROM ' . _DB_PREFIX_ . 'order_detail WHERE ' . $order),
            'id_order_detail'
        );
        self::assertGreaterThanOrEqual(count($lines), count($detailIds));

        $db->insert('order_slip', [
            'id_customer' => 1, 'id_order' => self::ORDER_ID, 'partial' => 0, 'order_slip_type' => $refundType,
            'amount' => array_sum(array_map(static fn (array $line): float => $line['refund'][0] ?? 0.0, $lines)),
            'total_shipping_tax_incl' => $shipping[0], 'total_shipping_tax_excl' => $shipping[1],
            'shipping_cost_amount' => $shipping[0], 'shipping_cost' => (int) ($shipping[0] > 0),
            'date_add' => '2026-12-01 10:00:00', 'date_upd' => '2026-12-01 10:00:00',
        ]);
        $slipId = (int) $db->Insert_ID();

        $db->delete('order_detail_tax', 'id_order_detail IN (' . implode(',', array_map('intval', $detailIds)) . ')');
        foreach ($detailIds as $index => $detailId) {
            $where = 'id_order_detail = ' . (int) $detailId;
            if (!isset($lines[$index])) {
                $db->delete('order_detail', $where);
                continue;
            }

            $line = $lines[$index];
            [$priceTaxIncl, $priceTaxExcl] = $line['price'];
            $db->update('order_detail', [
                'product_quantity' => 1,
                'unit_price_tax_incl' => $priceTaxIncl, 'unit_price_tax_excl' => $priceTaxExcl,
                'total_price_tax_incl' => $priceTaxIncl, 'total_price_tax_excl' => $priceTaxExcl,
                'ecotax' => $line['ecotax'] ?? 0, 'ecotax_tax_rate' => 20, 'tax_computation_method' => 1,
            ], $where);
            foreach ($line['rates'] as $rate) {
                $db->insert('order_detail_tax', ['id_order_detail' => (int) $detailId, 'id_tax' => $this->getTaxId($rate)]);
            }
            if (isset($line['refund'])) {
                [$refundTaxIncl, $refundTaxExcl] = $line['refund'];
                $db->insert('order_slip_detail', [
                    'id_order_slip' => $slipId, 'id_order_detail' => (int) $detailId, 'product_quantity' => 1,
                    'unit_price_tax_incl' => $refundTaxIncl, 'unit_price_tax_excl' => $refundTaxExcl,
                    'total_price_tax_incl' => $refundTaxIncl, 'total_price_tax_excl' => $refundTaxExcl,
                    'amount_tax_incl' => $refundTaxIncl, 'amount_tax_excl' => $refundTaxExcl,
                ]);
            }
        }

        $prices = array_column($lines, 'price');
        $db->update('orders', [
            'total_products_wt' => array_sum(array_column($prices, 0)),
            'total_products' => array_sum(array_column($prices, 1)),
            'total_discounts' => $discount[0],
            'total_discounts_tax_incl' => $discount[0], 'total_discounts_tax_excl' => $discount[1],
            'carrier_tax_rate' => 20,
        ], $order);
        $db->delete('order_cart_rule', $order);
        $db->insert('order_cart_rule', [
            'id_order' => self::ORDER_ID, 'id_cart_rule' => 0, 'name' => 'Discount',
            'value' => $discount[0], 'value_tax_excl' => $discount[1], 'free_shipping' => (int) $freeShipping,
        ]);

        $smarty = clone Context::getContext()->smarty;
        $smarty->escape_html = false;

        return new HTMLTemplateOrderSlip(new OrderSlip($slipId), $smarty);
    }

    private function getTaxId(string $rate): int
    {
        if (!isset($this->taxIds[$rate])) {
            $tax = new Tax();
            $tax->rate = (float) $rate;
            $tax->active = true;
            $tax->name = [(int) Configuration::get('PS_LANG_DEFAULT') => 'Tax ' . $rate];
            self::assertTrue($tax->add());
            $this->taxIds[$rate] = (int) $tax->id;
        }

        return $this->taxIds[$rate];
    }
}

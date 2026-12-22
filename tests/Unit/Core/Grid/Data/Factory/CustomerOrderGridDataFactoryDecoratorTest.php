<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CustomerOrderGridDataFactoryDecorator;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;

class CustomerOrderGridDataFactoryDecoratorTest extends TestCase
{
    public function testEachOrderTotalIsFormattedInTheOrderCurrency(): void
    {
        $records = [
            ['id_order' => 1, 'total_paid_tax_incl' => '2.99', 'currency_iso_code' => 'EUR', 'valid' => 1, 'status' => 'Paid', 'nb_products' => 1],
            ['id_order' => 2, 'total_paid_tax_incl' => '11.97', 'currency_iso_code' => 'USD', 'valid' => 1, 'status' => 'Paid', 'nb_products' => 3],
            // An order whose currency row no longer exists keeps the context currency
            ['id_order' => 3, 'total_paid_tax_incl' => '5.00', 'currency_iso_code' => null, 'valid' => 0, 'status' => 'Canceled', 'nb_products' => 1],
        ];

        $decoratedFactory = $this->createMock(GridDataFactoryInterface::class);
        $decoratedFactory
            ->method('getData')
            ->willReturn(new GridData(new RecordCollection($records), count($records)));

        $locale = $this->createMock(LocaleInterface::class);
        $locale
            ->method('formatPrice')
            ->willReturnCallback(static function (int|float|string $number, string $currencyCode): string {
                return $currencyCode . ' ' . $number;
            });

        $decorator = new CustomerOrderGridDataFactoryDecorator($decoratedFactory, $locale, 'MXN');

        $data = $decorator->getData($this->createMock(SearchCriteriaInterface::class));

        $this->assertSame(
            [
                1 => 'EUR 2.99',
                2 => 'USD 11.97',
                3 => 'MXN 5.00',
            ],
            array_column($data->getRecords()->all(), 'total_paid_tax_incl', 'id_order')
        );
    }
}

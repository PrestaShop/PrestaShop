<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartForViewing;
use PrestaShop\PrestaShop\Core\Domain\Cart\QueryResult\CartView;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CustomerCartGridDataFactoryDecorator;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;

class CustomerCartGridDataFactoryDecoratorTest extends TestCase
{
    public function testEachCartTotalIsFormattedInTheCartCurrency(): void
    {
        $records = [
            ['id_cart' => 1, 'currency_iso_code' => 'USD'],
            ['id_cart' => 2, 'currency_iso_code' => 'BRL'],
            // A cart whose currency row no longer exists keeps the context currency
            ['id_cart' => 3, 'currency_iso_code' => null],
        ];
        $totals = [1 => 11.97, 2 => 40.0, 3 => 3.5];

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

        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus
            ->method('handle')
            ->willReturnCallback(static function (GetCartForViewing $query) use ($totals): CartView {
                $cartId = $query->getCartId()->getValue();

                return new CartView($cartId, 1, [], [], ['total' => $totals[$cartId]]);
            });

        $decorator = new CustomerCartGridDataFactoryDecorator($decoratedFactory, $locale, 'MXN', $queryBus);

        $data = $decorator->getData($this->createMock(SearchCriteriaInterface::class));

        $this->assertSame(
            [
                1 => 'USD 11.97',
                2 => 'BRL 40',
                3 => 'MXN 3.5',
            ],
            array_column($data->getRecords()->all(), 'total', 'id_cart')
        );
    }
}

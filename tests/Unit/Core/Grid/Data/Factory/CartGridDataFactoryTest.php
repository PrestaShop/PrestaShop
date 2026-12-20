<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\CurrencyContext;
use PrestaShop\PrestaShop\Core\Domain\Cart\CartStatus;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartForViewing;
use PrestaShop\PrestaShop\Core\Domain\Cart\QueryResult\CartView;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CartGridDataFactory;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;
use PrestaShopBundle\Translation\TranslatorInterface;

class CartGridDataFactoryTest extends TestCase
{
    public function testEachCartTotalIsFormattedInTheCartCurrency(): void
    {
        $records = [
            $this->createRecord(1, 'USD'),
            $this->createRecord(2, 'EUR'),
            // A cart whose currency row no longer exists keeps the context currency
            $this->createRecord(3, null),
        ];
        $totals = [1 => 11.97, 2 => 25.5, 3 => 7.0];

        $factory = new CartGridDataFactory(
            $this->createDecoratedFactory($records),
            $this->createTranslator(),
            $this->createLocale(),
            $this->createQueryBus($totals),
            $this->createCurrencyContext('MXN')
        );

        $data = $factory->getData($this->createMock(SearchCriteriaInterface::class));
        $cartTotals = array_column($data->getRecords()->all(), 'cart_total', 'id_cart');

        $this->assertSame(
            [
                1 => 'USD 11.97',
                2 => 'EUR 25.5',
                3 => 'MXN 7',
            ],
            $cartTotals
        );
        $this->assertSame(3, $data->getRecordsTotal());
    }

    /**
     * @return array<string, mixed>
     */
    private function createRecord(int $cartId, ?string $currencyIsoCode): array
    {
        return [
            'id_cart' => $cartId,
            'status' => CartStatus::NOT_ORDERED,
            'customer_online' => 0,
            'currency_iso_code' => $currencyIsoCode,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $records
     */
    private function createDecoratedFactory(array $records): GridDataFactoryInterface
    {
        $decoratedFactory = $this->createMock(GridDataFactoryInterface::class);
        $decoratedFactory
            ->method('getData')
            ->willReturn(new GridData(new RecordCollection($records), count($records)));

        return $decoratedFactory;
    }

    private function createTranslator(): TranslatorInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return $translator;
    }

    private function createLocale(): LocaleInterface
    {
        $locale = $this->createMock(LocaleInterface::class);
        $locale
            ->method('formatPrice')
            ->willReturnCallback(static function (int|float|string $number, string $currencyCode): string {
                return $currencyCode . ' ' . $number;
            });

        return $locale;
    }

    /**
     * @param array<int, float> $totals
     */
    private function createQueryBus(array $totals): CommandBusInterface
    {
        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus
            ->method('handle')
            ->willReturnCallback(static function (GetCartForViewing $query) use ($totals): CartView {
                $cartId = $query->getCartId()->getValue();

                return new CartView($cartId, 1, [], [], ['total_products' => $totals[$cartId]]);
            });

        return $queryBus;
    }

    private function createCurrencyContext(string $isoCode): CurrencyContext
    {
        $currencyContext = $this->createMock(CurrencyContext::class);
        $currencyContext->method('getIsoCode')->willReturn($isoCode);

        return $currencyContext;
    }
}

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
    public function testEachCartTotalIsFormattedInTheCurrencyOfItsCart(): void
    {
        $records = [
            $this->createCartRecord(1, 'USD'),
            $this->createCartRecord(2, 'EUR'),
            $this->createCartRecord(3, 'MXN'),
        ];

        $formatted = $this->getFormattedCartTotals($records, 'MXN');

        $this->assertSame(['11.97 USD', '22.97 EUR', '33.97 MXN'], $formatted);
    }

    public function testCartTotalFallsBackToTheContextCurrencyWhenTheCartCurrencyIsUnknown(): void
    {
        $records = [
            $this->createCartRecord(1, null),
        ];

        $formatted = $this->getFormattedCartTotals($records, 'MXN');

        $this->assertSame(['11.97 MXN'], $formatted);
    }

    /**
     * @param array<int, array<string, mixed>> $records
     *
     * @return string[]
     */
    private function getFormattedCartTotals(array $records, string $contextCurrencyIsoCode): array
    {
        $cartDataFactory = $this->createMock(GridDataFactoryInterface::class);
        $cartDataFactory
            ->method('getData')
            ->willReturn(new GridData(new RecordCollection($records), count($records)));

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $locale = $this->createMock(LocaleInterface::class);
        $locale
            ->method('formatPrice')
            ->willReturnCallback(static function ($number, string $currencyCode): string {
                return sprintf('%.2f %s', $number, $currencyCode);
            });

        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus
            ->method('handle')
            ->willReturnCallback(function (GetCartForViewing $query): CartView {
                $cartId = $query->getCartId()->getValue();
                $cartView = $this->createMock(CartView::class);
                $cartView->method('getCartSummary')->willReturn(['total_products' => $cartId * 11 + 0.97]);

                return $cartView;
            });

        $currencyContext = $this->createMock(CurrencyContext::class);
        $currencyContext->method('getIsoCode')->willReturn($contextCurrencyIsoCode);

        $factory = new CartGridDataFactory($cartDataFactory, $translator, $locale, $queryBus, $currencyContext);
        $data = $factory->getData($this->createMock(SearchCriteriaInterface::class));

        return array_map(
            static function (array $record): string {
                return $record['cart_total'];
            },
            $data->getRecords()->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createCartRecord(int $cartId, ?string $currencyIsoCode): array
    {
        return [
            'id_cart' => $cartId,
            'currency_iso_code' => $currencyIsoCode,
            'status' => CartStatus::NOT_ORDERED,
            'customer_online' => 0,
        ];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Data\Factory;

use LogicException;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\CurrencyContext;
use PrestaShop\PrestaShop\Core\Domain\Cart\CartStatus;
use PrestaShop\PrestaShop\Core\Domain\Cart\Query\GetCartTotalForViewing;
use PrestaShop\PrestaShop\Core\Domain\Cart\QueryResult\CartTotalForViewing;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CartGridDataFactory;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\CustomerCartGridDataFactoryDecorator;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;
use PrestaShopBundle\Translation\TranslatorInterface;

final class CartTotalsGridDataFactoryTest extends TestCase
{
    public function testMainGridRequestsOnlyProductsAndKeepsItsMetadata(): void
    {
        $rows = new RecordCollection([
            ['id_cart' => 42, 'status' => CartStatus::ABANDONED_CART, 'customer_online' => 0],
        ]);
        $inner = $this->createMock(GridDataFactoryInterface::class);
        $inner->method('getData')->willReturn(new GridData($rows, 123, 'SELECT carts'));
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->expects($this->once())->method('handle')->with(self::callback(
            static fn (GetCartTotalForViewing $query): bool => $query->getCartId()->getValue() === 42
                && $query->isProductsOnly()
        ))->willReturn(new CartTotalForViewing(null, 120.0));
        $locale = $this->createMock(LocaleInterface::class);
        $locale->expects($this->once())->method('formatPrice')->with(120.0, 'EUR')->willReturn('120.00 EUR');
        $currency = $this->createMock(CurrencyContext::class);
        $currency->method('getIsoCode')->willReturn('EUR');
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $factory = new CartGridDataFactory($inner, $translator, $locale, $bus, $currency);
        $data = $factory->getData($this->createMock(SearchCriteriaInterface::class));

        self::assertSame('120.00 EUR', $data->getRecords()->all()[0]['cart_total']);
        self::assertSame(123, $data->getRecordsTotal());
        self::assertSame('SELECT carts', $data->getQuery());
    }

    public function testCustomerGridStillRequestsAndDisplaysTheFullTotal(): void
    {
        $inner = $this->createMock(GridDataFactoryInterface::class);
        $inner->method('getData')->willReturn(new GridData(new RecordCollection([['id_cart' => 42]]), 1, 'SELECT customer carts'));
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->expects($this->once())->method('handle')->with(self::callback(
            static fn (GetCartTotalForViewing $query): bool => $query->getCartId()->getValue() === 42 && !$query->isProductsOnly()
        ))->willReturn(new CartTotalForViewing(135.0, 120.0));
        $locale = $this->createMock(LocaleInterface::class);
        $locale->expects($this->once())->method('formatPrice')->with(135.0, 'EUR')->willReturn('135.00 EUR');

        $factory = new CustomerCartGridDataFactoryDecorator($inner, $locale, 'EUR', $bus);
        $data = $factory->getData($this->createMock(SearchCriteriaInterface::class));

        self::assertSame('135.00 EUR', $data->getRecords()->all()[0]['total']);
    }

    public function testFullTotalIsStillRequestedByDefault(): void
    {
        self::assertFalse((new GetCartTotalForViewing(42))->isProductsOnly());
        $result = new CartTotalForViewing(135.0, 120.0);
        self::assertSame(135.0, $result->getTotal());
        self::assertSame(120.0, $result->getTotalProducts());
    }

    public function testAnOmittedFullTotalCannotBeDisplayedAsZeroOrAsTheProductsTotal(): void
    {
        $result = new CartTotalForViewing(null, 120.0);
        self::assertSame(120.0, $result->getTotalProducts());
        $this->expectException(LogicException::class);
        $result->getTotal();
    }
}

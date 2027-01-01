<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Core\Domain\Order\QueryResult;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\LinkedOrdersForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderCustomerForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderDiscountsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderDocumentsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderHistoryForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderInvoiceAddressForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderMessagesForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderPaymentsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderPricesForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderProductsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderReturnsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderShipmentsForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderShippingAddressForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderShippingForViewing;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderSourcesForViewing;

class OrderForViewingTest extends TestCase
{
    public function testConstruct(): void
    {
        $mockCreatedAt = new DateTimeImmutable();
        $mockCustomer = $this->createMock(OrderCustomerForViewing::class);
        $mockShippingAddress = $this->createMock(OrderShippingAddressForViewing::class);
        $mockInvoiceAddress = $this->createMock(OrderInvoiceAddressForViewing::class);
        $mockProducts = $this->createMock(OrderProductsForViewing::class);
        $mockHistory = $this->createMock(OrderHistoryForViewing::class);
        $mockDocuments = $this->createMock(OrderDocumentsForViewing::class);
        $mockShipping = $this->createMock(OrderShippingForViewing::class);
        $mockReturns = $this->createMock(OrderReturnsForViewing::class);
        $mockPayments = $this->createMock(OrderPaymentsForViewing::class);
        $mockMessages = $this->createMock(OrderMessagesForViewing::class);
        $mockPrices = $this->createMock(OrderPricesForViewing::class);
        $mockDiscounts = $this->createMock(OrderDiscountsForViewing::class);
        $mockSources = $this->createMock(OrderSourcesForViewing::class);
        $mockLinkedOrders = $this->createMock(LinkedOrdersForViewing::class);
        $mockShipments = $this->createMock(OrderShipmentsForViewing::class);

        $instance = new OrderForViewing(
            0,
            1,
            2,
            'a',
            3,
            'b',
            true,
            'c',
            true,
            true,
            true,
            true,
            true,
            true,
            true,
            $mockCreatedAt,
            $mockCustomer,
            $mockShippingAddress,
            $mockInvoiceAddress,
            $mockProducts,
            $mockHistory,
            $mockDocuments,
            $mockShipping,
            $mockReturns,
            $mockPayments,
            $mockMessages,
            $mockPrices,
            $mockDiscounts,
            $mockSources,
            $mockLinkedOrders,
            $mockShipments
        );

        self::assertSame(0, $instance->getId());
        self::assertSame(1, $instance->getCurrencyId());
        self::assertSame(2, $instance->getCarrierId());
        self::assertSame('a', $instance->getCarrierName());
        self::assertSame(3, $instance->getShopId());
        self::assertSame('b', $instance->getReference());
        self::assertTrue($instance->isVirtual());
        self::assertSame('c', $instance->getTaxMethod());
        self::assertTrue($instance->isTaxIncluded());
        self::assertTrue($instance->isValid());
        self::assertTrue($instance->hasBeenPaid());
        self::assertTrue($instance->hasInvoice());
        self::assertTrue($instance->isDelivered());
        self::assertTrue($instance->isShipped());
        self::assertTrue($instance->isInvoiceManagementIsEnabled());
        self::assertSame($mockCreatedAt, $instance->getCreatedAt());
        self::assertSame($mockCustomer, $instance->getCustomer());
        self::assertSame($mockShippingAddress, $instance->getShippingAddress());
        self::assertSame($mockInvoiceAddress, $instance->getInvoiceAddress());
        self::assertSame($mockProducts, $instance->getProducts());
        self::assertSame($mockHistory, $instance->getHistory());
        self::assertSame($mockDocuments, $instance->getDocuments());
        self::assertSame($mockShipping, $instance->getShipping());
        self::assertSame($mockReturns, $instance->getReturns());
        self::assertSame($mockPayments, $instance->getPayments());
        self::assertSame($mockMessages, $instance->getMessages());
        self::assertSame($mockPrices, $instance->getPrices());
        self::assertSame($mockDiscounts, $instance->getDiscounts());
        self::assertSame($mockSources, $instance->getSources());
        self::assertSame($mockLinkedOrders, $instance->getLinkedOrders());
        self::assertSame($mockShipments, $instance->getShipments());
        self::assertSame('', $instance->getShippingAddressFormatted());
        self::assertSame('', $instance->getInvoiceAddressFormatted());
    }

    public function testConstructWithShippingAddressFormatted(): void
    {
        $createdAt = new DateTimeImmutable();
        $mockCustomer = $this->createMock(OrderCustomerForViewing::class);
        $mockShippingAddress = $this->createMock(OrderShippingAddressForViewing::class);
        $mockInvoiceAddress = $this->createMock(OrderInvoiceAddressForViewing::class);
        $mockProducts = $this->createMock(OrderProductsForViewing::class);
        $mockHistory = $this->createMock(OrderHistoryForViewing::class);
        $mockDocuments = $this->createMock(OrderDocumentsForViewing::class);
        $mockShipping = $this->createMock(OrderShippingForViewing::class);
        $mockReturns = $this->createMock(OrderReturnsForViewing::class);
        $mockPayments = $this->createMock(OrderPaymentsForViewing::class);
        $mockMessages = $this->createMock(OrderMessagesForViewing::class);
        $mockPrices = $this->createMock(OrderPricesForViewing::class);
        $mockDiscounts = $this->createMock(OrderDiscountsForViewing::class);
        $mockSources = $this->createMock(OrderSourcesForViewing::class);
        $mockLinkedOrders = $this->createMock(LinkedOrdersForViewing::class);
        $mockShipments = $this->createMock(OrderShipmentsForViewing::class);

        $instance = new OrderForViewing(
            0,
            1,
            2,
            'a',
            3,
            'b',
            true,
            'c',
            true,
            true,
            true,
            true,
            true,
            true,
            true,
            $createdAt,
            $mockCustomer,
            $mockShippingAddress,
            $mockInvoiceAddress,
            $mockProducts,
            $mockHistory,
            $mockDocuments,
            $mockShipping,
            $mockReturns,
            $mockPayments,
            $mockMessages,
            $mockPrices,
            $mockDiscounts,
            $mockSources,
            $mockLinkedOrders,
            $mockShipments,
            'd'
        );

        self::assertSame(0, $instance->getId());
        self::assertSame(1, $instance->getCurrencyId());
        self::assertSame(2, $instance->getCarrierId());
        self::assertSame('a', $instance->getCarrierName());
        self::assertSame(3, $instance->getShopId());
        self::assertSame('b', $instance->getReference());
        self::assertTrue($instance->isVirtual());
        self::assertSame('c', $instance->getTaxMethod());
        self::assertTrue($instance->isTaxIncluded());
        self::assertTrue($instance->isValid());
        self::assertTrue($instance->hasBeenPaid());
        self::assertTrue($instance->hasInvoice());
        self::assertTrue($instance->isDelivered());
        self::assertTrue($instance->isShipped());
        self::assertTrue($instance->isInvoiceManagementIsEnabled());
        self::assertSame($createdAt, $instance->getCreatedAt());
        self::assertSame($mockCustomer, $instance->getCustomer());
        self::assertSame($mockShippingAddress, $instance->getShippingAddress());
        self::assertSame($mockInvoiceAddress, $instance->getInvoiceAddress());
        self::assertSame($mockProducts, $instance->getProducts());
        self::assertSame($mockHistory, $instance->getHistory());
        self::assertSame($mockDocuments, $instance->getDocuments());
        self::assertSame($mockShipping, $instance->getShipping());
        self::assertSame($mockReturns, $instance->getReturns());
        self::assertSame($mockPayments, $instance->getPayments());
        self::assertSame($mockMessages, $instance->getMessages());
        self::assertSame($mockPrices, $instance->getPrices());
        self::assertSame($mockDiscounts, $instance->getDiscounts());
        self::assertSame($mockSources, $instance->getSources());
        self::assertSame($mockLinkedOrders, $instance->getLinkedOrders());
        self::assertSame($mockShipments, $instance->getShipments());
        self::assertSame('d', $instance->getShippingAddressFormatted());
        self::assertSame('', $instance->getInvoiceAddressFormatted());
    }

    public function testConstructWithInvoiceAddressFormatted(): void
    {
        $createdAt = new DateTimeImmutable();
        $mockCustomer = $this->createMock(OrderCustomerForViewing::class);
        $mockShippingAddress = $this->createMock(OrderShippingAddressForViewing::class);
        $mockInvoiceAddress = $this->createMock(OrderInvoiceAddressForViewing::class);
        $mockProducts = $this->createMock(OrderProductsForViewing::class);
        $mockHistory = $this->createMock(OrderHistoryForViewing::class);
        $mockDocuments = $this->createMock(OrderDocumentsForViewing::class);
        $mockShipping = $this->createMock(OrderShippingForViewing::class);
        $mockReturns = $this->createMock(OrderReturnsForViewing::class);
        $mockPayments = $this->createMock(OrderPaymentsForViewing::class);
        $mockMessages = $this->createMock(OrderMessagesForViewing::class);
        $mockPrices = $this->createMock(OrderPricesForViewing::class);
        $mockDiscounts = $this->createMock(OrderDiscountsForViewing::class);
        $mockSources = $this->createMock(OrderSourcesForViewing::class);
        $mockLinkedOrders = $this->createMock(LinkedOrdersForViewing::class);
        $mockShipments = $this->createMock(OrderShipmentsForViewing::class);

        $instance = new OrderForViewing(
            0,
            1,
            2,
            'a',
            3,
            'b',
            true,
            'c',
            true,
            true,
            true,
            true,
            true,
            true,
            true,
            $createdAt,
            $mockCustomer,
            $mockShippingAddress,
            $mockInvoiceAddress,
            $mockProducts,
            $mockHistory,
            $mockDocuments,
            $mockShipping,
            $mockReturns,
            $mockPayments,
            $mockMessages,
            $mockPrices,
            $mockDiscounts,
            $mockSources,
            $mockLinkedOrders,
            $mockShipments,
            'd',
            'e'
        );

        self::assertSame(0, $instance->getId());
        self::assertSame(1, $instance->getCurrencyId());
        self::assertSame(2, $instance->getCarrierId());
        self::assertSame('a', $instance->getCarrierName());
        self::assertSame(3, $instance->getShopId());
        self::assertSame('b', $instance->getReference());
        self::assertTrue($instance->isVirtual());
        self::assertSame('c', $instance->getTaxMethod());
        self::assertTrue($instance->isTaxIncluded());
        self::assertTrue($instance->isValid());
        self::assertTrue($instance->hasBeenPaid());
        self::assertTrue($instance->hasInvoice());
        self::assertTrue($instance->isDelivered());
        self::assertTrue($instance->isShipped());
        self::assertTrue($instance->isInvoiceManagementIsEnabled());
        self::assertSame($createdAt, $instance->getCreatedAt());
        self::assertSame($mockCustomer, $instance->getCustomer());
        self::assertSame($mockShippingAddress, $instance->getShippingAddress());
        self::assertSame($mockInvoiceAddress, $instance->getInvoiceAddress());
        self::assertSame($mockProducts, $instance->getProducts());
        self::assertSame($mockHistory, $instance->getHistory());
        self::assertSame($mockDocuments, $instance->getDocuments());
        self::assertSame($mockShipping, $instance->getShipping());
        self::assertSame($mockReturns, $instance->getReturns());
        self::assertSame($mockPayments, $instance->getPayments());
        self::assertSame($mockMessages, $instance->getMessages());
        self::assertSame($mockPrices, $instance->getPrices());
        self::assertSame($mockDiscounts, $instance->getDiscounts());
        self::assertSame($mockSources, $instance->getSources());
        self::assertSame($mockLinkedOrders, $instance->getLinkedOrders());
        self::assertSame($mockShipments, $instance->getShipments());
        self::assertSame('d', $instance->getShippingAddressFormatted());
        self::assertSame('e', $instance->getInvoiceAddressFormatted());
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Order\Product\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Order\Product\Command\AddProductToOrderCommand;

class AddProductToOrderCommandTest extends TestCase
{
    public function testConstructorMatchesWithNewInvoiceFactory(): void
    {
        $direct = new AddProductToOrderCommand(1, 2, 3, '10.00', '8.00', 4, null, true, 5, 6, false);
        $factory = AddProductToOrderCommand::withNewInvoice(1, 2, 3, '10.00', '8.00', 4, true, 5, 6, false);

        $this->assertSameCommand($factory, $direct);
        $this->assertNull($direct->getOrderInvoiceId());
        $this->assertTrue($direct->hasFreeShipping());
        $this->assertSame(5, $direct->getShipmentId());
        $this->assertSame(6, $direct->getCarrierId());
        $this->assertFalse($direct->isVirtual());
    }

    public function testConstructorMatchesToExistingInvoiceFactory(): void
    {
        $direct = new AddProductToOrderCommand(1, 2, 3, '10.00', '8.00', 4, 99, null, 5, 6, true);
        $factory = AddProductToOrderCommand::toExistingInvoice(1, 99, 2, 3, '10.00', '8.00', 4, 5, 6, true);

        $this->assertSameCommand($factory, $direct);
        $this->assertSame(99, $direct->getOrderInvoiceId());
        $this->assertNull($direct->hasFreeShipping());
        $this->assertSame(5, $direct->getShipmentId());
        $this->assertSame(6, $direct->getCarrierId());
        $this->assertTrue($direct->isVirtual());
    }

    public function testConstructorWithoutOptionalArgs(): void
    {
        $instance = new AddProductToOrderCommand(1, 2, 0, '10.00', '8.00', 4);

        $this->assertSame(1, $instance->getOrderId()->getValue());
        $this->assertSame(2, $instance->getProductId()->getValue());
        $this->assertNull($instance->getCombinationId());
        $this->assertSame(4, $instance->getProductQuantity());
        $this->assertNull($instance->getOrderInvoiceId());
        $this->assertNull($instance->hasFreeShipping());
        $this->assertNull($instance->getShipmentId());
        $this->assertNull($instance->getCarrierId());
        $this->assertNull($instance->isVirtual());
    }

    public function testConstructorRejectsExistingInvoiceWithFreeShipping(): void
    {
        $this->expectException(OrderConstraintException::class);
        $this->expectExceptionCode(OrderConstraintException::INVALID_INVOICE_FOR_FREE_SHIPPING);

        new AddProductToOrderCommand(1, 2, 3, '10.00', '8.00', 4, 99, false);
    }

    private function assertSameCommand(AddProductToOrderCommand $expected, AddProductToOrderCommand $actual): void
    {
        $this->assertSame($expected->getOrderId()->getValue(), $actual->getOrderId()->getValue());
        $this->assertSame($expected->getProductId()->getValue(), $actual->getProductId()->getValue());
        $this->assertSame($expected->getCombinationId()?->getValue(), $actual->getCombinationId()?->getValue());
        $this->assertSame((string) $expected->getProductPriceTaxIncluded(), (string) $actual->getProductPriceTaxIncluded());
        $this->assertSame((string) $expected->getProductPriceTaxExcluded(), (string) $actual->getProductPriceTaxExcluded());
        $this->assertSame($expected->getProductQuantity(), $actual->getProductQuantity());
        $this->assertSame($expected->getOrderInvoiceId(), $actual->getOrderInvoiceId());
        $this->assertSame($expected->hasFreeShipping(), $actual->hasFreeShipping());
        $this->assertSame($expected->getShipmentId(), $actual->getShipmentId());
        $this->assertSame($expected->getCarrierId(), $actual->getCarrierId());
        $this->assertSame($expected->isVirtual(), $actual->isVirtual());
    }
}

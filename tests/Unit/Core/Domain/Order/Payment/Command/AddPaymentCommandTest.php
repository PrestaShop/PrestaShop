<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\Domain\Order\Payment\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\NegativePaymentAmountException;
use PrestaShop\PrestaShop\Core\Domain\Order\Exception\OrderConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Order\Payment\Command\AddPaymentCommand;

class AddPaymentCommandTest extends TestCase
{
    public function testAmountIsNegative(): void
    {
        $this->expectException(NegativePaymentAmountException::class);
        $this->expectExceptionMessage('The amount should be greater than 0.');
        new AddPaymentCommand(1, date('Y-m-d'), 'Check', '-1', 2, 3);
    }

    public function testPaymentMethodIsEmpty(): void
    {
        $this->expectException(OrderConstraintException::class);
        $this->expectExceptionMessage('The selected payment method is invalid.');
        new AddPaymentCommand(1, date('Y-m-d'), '', '0', 2, 3);
    }

    /**
     * @param string $invalidChar
     */
    #[DataProvider('getInvalidChars')]
    public function testPaymentMethodWithInvalidCharacters(string $invalidChar): void
    {
        $this->expectException(OrderConstraintException::class);
        $this->expectExceptionMessage('The selected payment method is invalid.');
        new AddPaymentCommand(1, date('Y-m-d'), $invalidChar . 'Check', '0', 2, 3);
    }

    public static function getInvalidChars(): iterable
    {
        foreach (str_split(AddPaymentCommand::INVALID_CHARACTERS_NAME) as $invalidChar) {
            yield [$invalidChar];
        }
    }

    public function testConstruct(): void
    {
        $instance = new AddPaymentCommand(1, date('Y-m-d'), 'Check', '0', 2, 3);

        $this->assertEquals(1, $instance->getOrderId()->getValue());
        $this->assertEquals(date('Y-m-d'), $instance->getPaymentDate()->format('Y-m-d'));
        $this->assertEquals('Check', $instance->getPaymentMethod());
        $this->assertEquals('0', $instance->getPaymentAmount()->__toString());
        $this->assertEquals(2, $instance->getPaymentCurrencyId()->getValue());
        $this->assertEquals(3, $instance->getEmployeeId()->getValue());
        $this->assertNull($instance->getOrderInvoiceId());
        $this->assertNull($instance->getPaymentTransactionId());
    }

    public function testConstructWithOrderInvoiceId(): void
    {
        $instance = new AddPaymentCommand(1, date('Y-m-d'), 'Check', '0', 2, 3, 4);

        $this->assertEquals(1, $instance->getOrderId()->getValue());
        $this->assertEquals(date('Y-m-d'), $instance->getPaymentDate()->format('Y-m-d'));
        $this->assertEquals('Check', $instance->getPaymentMethod());
        $this->assertEquals('0', $instance->getPaymentAmount()->__toString());
        $this->assertEquals(2, $instance->getPaymentCurrencyId()->getValue());
        $this->assertEquals(3, $instance->getEmployeeId()->getValue());
        $this->assertEquals(4, $instance->getOrderInvoiceId());
        $this->assertNull($instance->getPaymentTransactionId());
    }

    public function testConstructWithTransactionId(): void
    {
        $instance = new AddPaymentCommand(1, date('Y-m-d'), 'Check', '0', 2, 3, 4, 'TransactionId');

        $this->assertEquals(1, $instance->getOrderId()->getValue());
        $this->assertEquals(date('Y-m-d'), $instance->getPaymentDate()->format('Y-m-d'));
        $this->assertEquals('Check', $instance->getPaymentMethod());
        $this->assertEquals('0', $instance->getPaymentAmount()->__toString());
        $this->assertEquals(2, $instance->getPaymentCurrencyId()->getValue());
        $this->assertEquals(3, $instance->getEmployeeId()->getValue());
        $this->assertEquals(4, $instance->getOrderInvoiceId());
        $this->assertEquals('TransactionId', $instance->getPaymentTransactionId());
    }
}

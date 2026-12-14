<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Address\Command\EditOrderAddressCommand;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Domain\Order\OrderAddressType;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\OrderAddressFormDataHandler;

class OrderAddressFormDataHandlerTest extends TestCase
{
    /**
     * @dataProvider getAddressTypes
     */
    public function testUpdateReturnsTheAddressIdInsteadOfTheOrderId(string $addressType): void
    {
        $command = new EditOrderAddressCommand(12, $addressType);
        $command->setAddressAlias('Updated address');

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('handle')
            ->with($this->equalTo($command))
            ->willReturn(new AddressId(42));

        $handler = new OrderAddressFormDataHandler($commandBus);

        $this->assertSame(42, $handler->update(12, [
            'address_type' => $addressType,
            'alias' => 'Updated address',
        ]));
    }

    public static function getAddressTypes(): iterable
    {
        yield 'delivery address' => [OrderAddressType::DELIVERY_ADDRESS_TYPE];
        yield 'invoice address' => [OrderAddressType::INVOICE_ADDRESS_TYPE];
    }
}

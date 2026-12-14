<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Customer\CustomerDataProvider;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Address\Command\EditCustomerAddressCommand;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\AddressFormDataHandler;

class AddressFormDataHandlerTest extends TestCase
{
    /**
     * @dataProvider getUpdatedAddressIds
     */
    public function testUpdateReturnsTheAddressIdReturnedByTheCommandBus(int $updatedAddressId): void
    {
        $command = new EditCustomerAddressCommand(12);
        $command->setAddressAlias('Updated address');

        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus->expects($this->once())
            ->method('handle')
            ->with($this->equalTo($command))
            ->willReturn(new AddressId($updatedAddressId));

        $handler = new AddressFormDataHandler($commandBus, $this->createMock(CustomerDataProvider::class));

        $this->assertSame($updatedAddressId, $handler->update(12, ['alias' => 'Updated address']));
    }

    public static function getUpdatedAddressIds(): iterable
    {
        yield 'unchanged address id' => [12];
        yield 'duplicated address id' => [42];
    }
}

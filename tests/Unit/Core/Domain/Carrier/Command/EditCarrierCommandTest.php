<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Carrier\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\EditCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;

class EditCarrierCommandTest extends TestCase
{
    public function testDeliveryTypeIsNullUntilItIsSet(): void
    {
        $this->assertNull((new EditCarrierCommand(1))->getDeliveryType());
    }

    public function testItHoldsTheGivenDeliveryType(): void
    {
        $command = new EditCarrierCommand(1);

        $this->assertSame($command, $command->setDeliveryType('pickup_point'));
        $this->assertSame('pickup_point', $command->getDeliveryType()->getValue());
    }

    #[DataProvider('getInvalidValues')]
    public function testItRejectsAnInvalidDeliveryType(string $deliveryType): void
    {
        $command = new EditCarrierCommand(1);

        $this->expectException(CarrierConstraintException::class);
        $this->expectExceptionCode(CarrierConstraintException::INVALID_DELIVERY_TYPE);

        $command->setDeliveryType($deliveryType);
    }

    public static function getInvalidValues(): iterable
    {
        yield 'unknown value' => ['relay'];
        yield 'wrong case' => ['Address_Delivery'];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Carrier\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\AddCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\OutOfRangeBehavior;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\ShippingMethod;

class AddCarrierCommandTest extends TestCase
{
    public function testDeliveryTypeIsUnspecifiedByDefault(): void
    {
        $this->assertSame('unspecified', $this->createCommand()->getDeliveryType()->getValue());
    }

    #[DataProvider('getDeliveryTypes')]
    public function testItHoldsTheGivenDeliveryType(string $deliveryType): void
    {
        $this->assertSame($deliveryType, $this->createCommand($deliveryType)->getDeliveryType()->getValue());
    }

    public static function getDeliveryTypes(): iterable
    {
        foreach (DeliveryType::AVAILABLE_VALUES as $deliveryType) {
            yield $deliveryType => [$deliveryType];
        }
    }

    public function testItRejectsAnInvalidDeliveryType(): void
    {
        $this->expectException(CarrierConstraintException::class);
        $this->expectExceptionCode(CarrierConstraintException::INVALID_DELIVERY_TYPE);

        $this->createCommand('relay');
    }

    private function createCommand(string ...$deliveryType): AddCarrierCommand
    {
        return new AddCarrierCommand(
            'Carrier name',
            [1 => 'Two days'],
            0,
            '',
            true,
            [1],
            false,
            false,
            ShippingMethod::BY_PRICE,
            OutOfRangeBehavior::USE_HIGHEST_RANGE,
            [1],
            [1],
            0,
            0,
            0,
            0,
            null,
            ...$deliveryType
        );
    }
}

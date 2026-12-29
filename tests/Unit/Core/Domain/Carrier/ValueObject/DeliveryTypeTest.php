<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Carrier\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;

class DeliveryTypeTest extends TestCase
{
    #[DataProvider('getValidValues')]
    public function testItAcceptsEachDeliveryType(string $value): void
    {
        $this->assertSame($value, (new DeliveryType($value))->getValue());
    }

    public static function getValidValues(): iterable
    {
        yield 'unspecified' => ['unspecified'];
        yield 'address delivery' => ['address_delivery'];
        yield 'store pickup' => ['store_pickup'];
        yield 'pickup point' => ['pickup_point'];
    }

    #[DataProvider('getInvalidValues')]
    public function testItRejectsAnyOtherValue(string $value): void
    {
        $this->expectException(CarrierConstraintException::class);
        $this->expectExceptionCode(CarrierConstraintException::INVALID_DELIVERY_TYPE);

        new DeliveryType($value);
    }

    public static function getInvalidValues(): iterable
    {
        yield 'empty string' => [''];
        yield 'wrong case' => ['Address_Delivery'];
        yield 'space instead of underscore' => ['address delivery'];
        yield 'leading space' => [' address_delivery'];
        yield 'partial value' => ['pickup'];
        yield 'relay' => ['relay'];
        yield 'locker' => ['locker'];
    }

    public function testAvailableValuesKeepTheEnumOrder(): void
    {
        $this->assertSame(
            ['unspecified', 'address_delivery', 'store_pickup', 'pickup_point'],
            DeliveryType::AVAILABLE_VALUES
        );
    }
}

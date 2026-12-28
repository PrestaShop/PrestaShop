<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;

/**
 * Tells how the customer gets an order shipped with a carrier
 */
final class DeliveryType
{
    /**
     * The merchant did not say how the carrier delivers
     */
    public const UNSPECIFIED = 'unspecified';

    /**
     * The carrier delivers to the address of the customer
     */
    public const HOME_DELIVERY = 'home_delivery';

    /**
     * The customer collects the order in a store of the merchant
     */
    public const STORE_PICKUP = 'store_pickup';

    /**
     * The customer collects the order at a third-party point, such as a relay or a locker
     */
    public const PICKUP_POINT = 'pickup_point';

    /**
     * A list of available values, in the order of the ENUM column
     */
    public const AVAILABLE_VALUES = [
        self::UNSPECIFIED,
        self::HOME_DELIVERY,
        self::STORE_PICKUP,
        self::PICKUP_POINT,
    ];

    private string $value;

    /**
     * @param value-of<DeliveryType::AVAILABLE_VALUES> $value
     *
     * @throws CarrierConstraintException
     */
    public function __construct(string $value)
    {
        $this->assertValue($value);
        $this->value = $value;
    }

    /**
     * @return value-of<DeliveryType::AVAILABLE_VALUES>
     */
    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * @throws CarrierConstraintException
     */
    private function assertValue(string $value): void
    {
        if (!in_array($value, self::AVAILABLE_VALUES, true)) {
            throw new CarrierConstraintException(
                sprintf(
                    'Invalid delivery type "%s". Valid types are: [%s]',
                    $value,
                    implode(', ', self::AVAILABLE_VALUES)
                ),
                CarrierConstraintException::INVALID_DELIVERY_TYPE
            );
        }
    }
}

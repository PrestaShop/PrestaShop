<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;

/**
 * Tells where the customer gets an order shipped with a carrier
 *
 * It does not tell whether an address is needed: the invoice needs one, and a carrier can need one for a pickup too.
 */
final class DeliveryType
{
    /**
     * The merchant did not choose a type
     */
    public const UNSPECIFIED = 'unspecified';

    /**
     * Delivered to the address that the customer gives, by a carrier or by the merchant
     */
    public const ADDRESS_DELIVERY = 'address_delivery';

    /**
     * Collected at a location of the merchant: store, showroom or warehouse
     */
    public const STORE_PICKUP = 'store_pickup';

    /**
     * Collected at a third-party location: relay point, locker, post office or carrier depot
     */
    public const PICKUP_POINT = 'pickup_point';

    /**
     * A list of available values, in the order of the ENUM column
     */
    public const AVAILABLE_VALUES = [
        self::UNSPECIFIED,
        self::ADDRESS_DELIVERY,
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

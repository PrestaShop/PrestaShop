<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Entity\Enum;

enum AddressTypeEnum: string
{
    case BOTH = 'both';
    case INVOICE = 'invoice';
    case DELIVERY = 'delivery';

    /**
     * @return list<self>
     */
    public static function billingTypes(): array
    {
        return [self::INVOICE, self::BOTH];
    }

    /**
     * @return list<self>
     */
    public static function deliveryTypes(): array
    {
        return [self::DELIVERY, self::BOTH];
    }

    /**
     * @return list<self>
     */
    public static function separateShippingTypes(): array
    {
        return [self::DELIVERY];
    }
}

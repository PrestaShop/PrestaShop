<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group;

final class CustomerGroupSettings
{
    /**
     * Configuration keys of the default customer groups
     */
    public const VISITORS_GROUP_KEY = 'PS_UNIDENTIFIED_GROUP';
    public const GUESTS_GROUP_KEY = 'PS_GUEST_GROUP';
    public const CUSTOMERS_GROUP_KEY = 'PS_CUSTOMER_GROUP';

    public const MAX_NAME_LENGTH = 32;
}

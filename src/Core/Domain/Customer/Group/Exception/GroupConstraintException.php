<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception;

/**
 * Is thrown when Group constraints are violated
 */
class GroupConstraintException extends GroupException
{
    /**
     * When invalid groupId value is provided
     */
    public const INVALID_ID = 10;

    public const INVALID_REDUCTION = 20;

    public const EMPTY_SHOP_LIST = 30;

    public const EMPTY_NAME = 40;

    public const NAME_TOO_LONG = 50;

    public const INVALID_NAME = 60;

    public const INVALID_PRICE_DISPLAY_METHOD = 70;

    /**
     * When a default group is not associated to any shop it is set for
     */
    public const GROUP_NOT_ASSOCIATED_TO_SHOP = 80;

    public const INVALID_CATEGORY_REDUCTION = 90;

    public const DUPLICATE_CATEGORY_REDUCTION = 100;

    /**
     * When the modules are set for a shop the group is not associated to
     */
    public const MODULES_SHOP_NOT_ASSOCIATED = 110;

    /**
     * When the employee associates the group to a shop they have no access to
     */
    public const UNAUTHORIZED_SHOP = 120;

    /**
     * When the group is removed from a shop that uses it as a default group
     */
    public const DEFAULT_GROUP_SHOP_REMOVED = 130;
}

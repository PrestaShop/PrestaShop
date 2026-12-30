<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception;

/**
 * Is thrown when the logged-in employee is not allowed to update the permissions
 */
class PermissionUpdateNotAllowedException extends PermissionException
{
    /**
     * When the employee cannot update permissions at all
     */
    public const MISSING_UPDATE_RIGHT = 1;

    /**
     * When the employee grants or removes a permission that they do not have
     */
    public const PERMISSION_NOT_OWNED = 2;
}

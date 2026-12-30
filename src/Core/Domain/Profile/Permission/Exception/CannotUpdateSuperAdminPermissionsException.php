<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception;

/**
 * Is thrown when updating the permissions of the super admin profile, which always has all of them
 */
class CannotUpdateSuperAdminPermissionsException extends PermissionException
{
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Exception;

/**
 * Is thrown when some constraint is violated in Profile subdomain
 */
class ProfileConstraintException extends ProfileException
{
    /**
     * @var int Code is used when invalid profile name is encountered
     */
    public const INVALID_NAME = 1;

    /**
     * @var int Code is used when a tab permission has a missing or invalid value
     */
    public const INVALID_TAB_PERMISSION = 2;

    /**
     * @var int Code is used when a module permission has a missing or invalid value
     */
    public const INVALID_MODULE_PERMISSION = 3;

    /**
     * @var int Code is used when the same tab is provided several times
     */
    public const DUPLICATED_TAB_PERMISSION = 4;

    /**
     * @var int Code is used when the same module is provided several times
     */
    public const DUPLICATED_MODULE_PERMISSION = 5;
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Module\Exception;

use PrestaShop\PrestaShop\Core\Exception\CoreException;

/**
 * Thrown when app/config/frozen_modules.json cannot be read, or when a module name to freeze is invalid.
 */
final class FrozenModuleConfigurationException extends CoreException
{
}

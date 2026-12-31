<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Module\Exception;

/**
 * Thrown when an action would replace the files of a module listed in app/config/frozen_modules.json.
 */
final class FrozenModuleException extends ModuleException
{
}

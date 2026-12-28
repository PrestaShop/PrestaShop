<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage\Exception;

use PrestaShop\PrestaShop\Core\Exception\CoreException;

/**
 * Base class of every storage failure, so that a caller can catch them all at once.
 */
class StorageException extends CoreException
{
}

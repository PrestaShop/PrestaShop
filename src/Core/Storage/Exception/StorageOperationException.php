<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage\Exception;

/**
 * Any failure other than a missing file: permissions, network, quota, a path leaving the storage
 * root, or a file type a public storage does not accept.
 */
class StorageOperationException extends StorageException
{
}

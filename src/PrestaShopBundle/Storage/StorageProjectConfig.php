<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

/**
 * Optional project file redefining the filesystems of the storages (ADR 0026), loaded by every
 * container after the core definitions. It is not versioned: app/config/storage.yml.dist is.
 */
final class StorageProjectConfig
{
    public const PATH = 'app/config/storage.yml';
}

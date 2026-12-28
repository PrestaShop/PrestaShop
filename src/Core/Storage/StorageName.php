<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage;

/**
 * Names of the storages provided by the core, one per location (ADR 0026).
 */
final class StorageName
{
    public const DOWNLOADS = 'downloads';
    public const IMAGES = 'images';
    public const MODULES_PRIVATE = 'modules_private';
    public const MODULES_PUBLIC = 'modules_public';
    public const UPLOADS = 'uploads';

    public const CORE_NAMES = [
        self::DOWNLOADS,
        self::IMAGES,
        self::MODULES_PRIVATE,
        self::MODULES_PUBLIC,
        self::UPLOADS,
    ];
}

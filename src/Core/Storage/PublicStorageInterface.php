<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage;

use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;

/**
 * A storage whose files are served as-is to anyone holding their URL.
 *
 * Its write methods refuse the file types that are not static (see the allow list of ADR 0027),
 * on every backend, as a file served by a bucket or a CDN never reaches the rules of the web server.
 *
 * Like StorageInterface, this interface is meant to be used, not implemented.
 */
interface PublicStorageInterface extends StorageInterface
{
    /**
     * URL the file is served at. On the local disk, it is built for the given shop, or the shop of the
     * context, or the default shop when there is no single shop in context. On another backend, it is
     * the public URL of the bucket or of its CDN, whatever the shop.
     *
     * @throws StorageOperationException
     */
    public function publicUrl(string $path, ?int $shopId = null): string;
}

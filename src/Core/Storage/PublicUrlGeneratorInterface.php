<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage;

/**
 * Builds the URL of a file served by the shop itself, used by the public storages on the local disk.
 *
 * @internal
 */
interface PublicUrlGeneratorInterface
{
    /**
     * @param string $webPath path of the storage root under the shop URL, such as "img/"
     * @param string $path URL-encoded path of the file, relative to the storage root
     */
    public function generate(string $webPath, string $path, ?int $shopId = null): string;
}

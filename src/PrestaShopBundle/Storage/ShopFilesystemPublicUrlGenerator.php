<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use Closure;
use League\Flysystem\Config;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use PrestaShop\PrestaShop\Core\Storage\PublicUrlGeneratorInterface;

/**
 * Public URL of a local filesystem served by the shop: "<shop URL><web path><path>". Another backend
 * gets its URL from its own configuration ("public_url"), so that a bucket without one fails instead of
 * returning the URL of a file the shop does not have.
 */
final class ShopFilesystemPublicUrlGenerator implements PublicUrlGenerator
{
    /**
     * Option of Filesystem::publicUrl() giving the shop of the URL, the shop of the context when null
     */
    public const SHOP_ID = 'prestashop_shop_id';

    /**
     * @param string $webPath path of the filesystem root under the shop URL, such as "img/"
     * @param Closure(): PublicUrlGeneratorInterface $shopUrlGenerator
     */
    public function __construct(
        private readonly string $webPath,
        private readonly Closure $shopUrlGenerator,
    ) {
    }

    public function publicUrl(string $path, Config $config): string
    {
        $shopId = $config->get(self::SHOP_ID);

        return ($this->shopUrlGenerator)()->generate($this->webPath, $path, $shopId === null ? null : (int) $shopId);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Cache\Clearer;

use Doctrine\Common\Cache\Psr6\CacheAdapter;
use Doctrine\Common\Cache\Psr6\DoctrineProvider;
use PrestaShop\PrestaShop\Core\Cache\Clearer\CacheClearerInterface;
use Psr\Cache\CacheItemPoolInterface;

final class DoctrineCacheClearer implements CacheClearerInterface
{
    private CacheItemPoolInterface $cache;

    public function __construct(
        CacheItemPoolInterface|DoctrineProvider $doctrineProvider
    ) {
        if ($doctrineProvider instanceof DoctrineProvider) {
            trigger_deprecation('prestashop/prestashop', '9.3', 'Passing a "%s" to "%s()" is deprecated, pass a "%s" instead.', DoctrineProvider::class, __METHOD__, CacheItemPoolInterface::class);
            $doctrineProvider = CacheAdapter::wrap($doctrineProvider);
        }
        $this->cache = $doctrineProvider;
    }

    /**
     * {@inheritdoc}
     */
    public function clear()
    {
        $this->cache->clear();
    }
}

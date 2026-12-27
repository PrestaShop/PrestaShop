<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Cache\Clearer;

use PrestaShop\PrestaShop\Core\Cache\Clearer\CacheClearerInterface;

/**
 * Class ClassIndexCacheClearer removes the class index of every environment, it is generated again by the next process.
 *
 * @internal
 */
final class ClassIndexCacheClearer implements CacheClearerInterface
{
    /**
     * {@inheritdoc}
     */
    public function clear()
    {
        foreach (glob(dirname(_PS_CACHE_DIR_) . '/*/class_index.php') ?: [] as $classIndex) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($classIndex, true);
            }
            @unlink($classIndex);
        }
    }
}

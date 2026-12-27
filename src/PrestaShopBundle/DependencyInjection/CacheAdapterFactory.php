<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\DependencyInjection;

use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * Class CacheAdapterFactory responsible for returning the right Cache adapter for the associated driver
 */
class CacheAdapterFactory
{
    public function getCacheAdapter(string $driver, ?string $redisDsn = null): AdapterInterface
    {
        if ($driver === 'apcu') {
            return new ApcuAdapter();
        } elseif ($driver === 'memcached') {
            return new MemcachedAdapter(
                AbstractAdapter::createConnection('memcached://localhost', ['lazy' => true])
            );
        } elseif ($driver === 'redis') {
            return new RedisAdapter(
                RedisAdapter::createConnection($this->resolveRedisDsn($redisDsn), ['lazy' => true])
            );
        }

        return new ArrayAdapter();
    }

    private function resolveRedisDsn(?string $redisDsn): string
    {
        $envDsn = getenv('PS_CACHE_REDIS_DSN');
        if (is_string($envDsn) && trim($envDsn) !== '') {
            return trim($envDsn);
        }

        if ($redisDsn !== null && trim($redisDsn) !== '') {
            return trim($redisDsn);
        }

        return 'redis://localhost';
    }
}

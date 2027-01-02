<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\DependencyInjection;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\DependencyInjection\CacheAdapterFactory;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Exception\InvalidArgumentException;

class CacheAdapterFactoryTest extends TestCase
{
    /**
     * @var CacheAdapterFactory
     */
    private $cacheAdapterFactory;

    public function setUp(): void
    {
        $this->cacheAdapterFactory = new CacheAdapterFactory();
    }

    #[DataProvider('getAdapterClassesForDriver')]
    public function testReturnValue(string $driver, string $expectedClass): void
    {
        if (
            ($driver === 'apcu' && !ApcuAdapter::isSupported())
            || ($driver === 'memcached' && !MemcachedAdapter::isSupported())
            || ($driver === 'redis' && !self::isRedisSupported())
        ) {
            $this->markTestSkipped(sprintf('%s is not supported', $driver));
        }

        $this->assertInstanceOf($expectedClass, $this->cacheAdapterFactory->getCacheAdapter($driver));
    }

    public static function getAdapterClassesForDriver(): array
    {
        return [
            ['apcu', ApcuAdapter::class],
            ['memcached', MemcachedAdapter::class],
            ['redis', RedisAdapter::class],
            ['array', ArrayAdapter::class],
            ['other', ArrayAdapter::class],
        ];
    }

    #[DataProvider('provideValidRedisDsns')]
    public function testRedisAdapterAcceptsCustomDsn(string $dsn): void
    {
        if (!self::isRedisSupported()) {
            $this->markTestSkipped('redis is not supported');
        }

        $adapter = $this->cacheAdapterFactory->getCacheAdapter('redis', $dsn);

        $this->assertInstanceOf(RedisAdapter::class, $adapter);
    }

    public static function provideValidRedisDsns(): array
    {
        return [
            'tcp' => ['redis://127.0.0.1:6379/2'],
            'tls' => ['rediss://127.0.0.1:6379/0'],
            'unix socket' => ['redis:///run/valkey/valkey.sock'],
        ];
    }

    public function testRedisAdapterUsesEnvironmentDsn(): void
    {
        if (!self::isRedisSupported()) {
            $this->markTestSkipped('redis is not supported');
        }

        $previous = getenv('PS_CACHE_REDIS_DSN');
        putenv('PS_CACHE_REDIS_DSN=redis://127.0.0.1:6379/3');

        try {
            $adapter = $this->cacheAdapterFactory->getCacheAdapter('redis');
            $this->assertInstanceOf(RedisAdapter::class, $adapter);
        } finally {
            putenv($previous === false ? 'PS_CACHE_REDIS_DSN' : 'PS_CACHE_REDIS_DSN=' . $previous);
        }
    }

    public function testRedisAdapterRejectsInvalidDsn(): void
    {
        $previous = getenv('PS_CACHE_REDIS_DSN');
        putenv('PS_CACHE_REDIS_DSN');

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->cacheAdapterFactory->getCacheAdapter('redis', 'http://127.0.0.1:6379');
        } finally {
            if ($previous !== false) {
                putenv('PS_CACHE_REDIS_DSN=' . $previous);
            }
        }
    }

    private static function isRedisSupported(): bool
    {
        return extension_loaded('redis') || extension_loaded('relay') || class_exists('Predis\Client');
    }
}

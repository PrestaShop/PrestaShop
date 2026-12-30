<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Util\CacheClearLocker;
use Symfony\Component\Filesystem\Filesystem;

final class CacheClearLockerTest extends TestCase
{
    public function testPersistentLockCanBeReopenedAfterCreationWithARestrictiveUmask(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/ps_cache_locker_test_' . bin2hex(random_bytes(16));
        $cacheDirectory = $directory . '/var/cache';
        $filesystem->mkdir($cacheDirectory, 0700);
        $locker = new class($directory) extends CacheClearLocker {
            private static string $projectDirectory;

            public function __construct(string $projectDirectory)
            {
                self::$projectDirectory = $projectDirectory;
            }

            protected static function getProjectDir(): string
            {
                return self::$projectDirectory;
            }
        };
        $lockPath = $cacheDirectory . '/admin_prod_cache_clear.lock';
        $originalUmask = umask(0077);
        try {
            self::assertTrue($locker::lock('prod', 'admin'));
            $locker::unlock('prod', 'admin');

            clearstatcache(true, $lockPath);
            self::assertFileExists($lockPath);
            if (DIRECTORY_SEPARATOR === '/') {
                self::assertSame(0666, fileperms($lockPath) & 0777);
            }
            self::assertTrue($locker::lock('prod', 'admin'));
        } finally {
            $locker::unlock('prod', 'admin');
            umask($originalUmask);
            $filesystem->remove($directory);
        }
    }
}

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
use Symfony\Component\Process\Process;

final class CacheClearLockerTest extends TestCase
{
    public function testMissingLockFileAllowsHttpContinuation(): void
    {
        $directory = sys_get_temp_dir() . '/ps_cache_locker_test_' . bin2hex(random_bytes(16));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory . '/var/cache', 0700);
        $phpCgi = getenv('PHP_CGI_BINARY') ?: dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (DIRECTORY_SEPARATOR === '\\' ? 'php-cgi.exe' : 'php-cgi');
        $fixture = __DIR__ . '/Fixtures/cache-clear-locker-http.php';

        try {
            if (!is_file($phpCgi)) {
                self::markTestSkipped('PHP-CGI is required to exercise the HTTP SAPI path.');
            }

            $process = new Process([$phpCgi, '-f', $fixture], env: [
                'PS_CACHE_LOCKER_TEST_PROJECT_DIR' => $directory,
            ]);
            $process->run();

            self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
        } finally {
            $filesystem->remove($directory);
        }
    }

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

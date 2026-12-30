<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Cache\Clearer\Symfony;

use AppKernel;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\Symfony\FilesystemKernelCacheClearer;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

class FilesystemKernelCacheClearerTest extends TestCase
{
    private string $tempCacheDir;

    protected function setUp(): void
    {
        $this->tempCacheDir = sys_get_temp_dir() . '/ps_fs_cache_clearer_test_' . uniqid('', true);
        mkdir($this->tempCacheDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempCacheDir)) {
            (new Filesystem())->remove($this->tempCacheDir);
        }
    }

    public function testClearKernelCacheLogsTrialNumberAndExceptionMessageOnFailure(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $filesystem = $this->createMock(Filesystem::class);
        $kernel = $this->createMock(AppKernel::class);
        $kernel->method('getCacheDir')->willReturn($this->tempCacheDir);

        $filesystem->expects($this->exactly(FilesystemKernelCacheClearer::MANUAL_REMOVAL_TRIALS))
            ->method('remove')
            ->with($this->tempCacheDir)
            ->willThrowException(new RuntimeException('Permission denied'));

        $errorMessages = [];
        $logger->method('error')
            ->willReturnCallback(static function (string $message) use (&$errorMessages): void {
                $errorMessages[] = $message;
            });

        $clearer = new FilesystemKernelCacheClearer($logger, $filesystem);

        $this->assertFalse($clearer->clearKernelCache($kernel, 'prod'));
        $this->assertSame(
            [
                'FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 1/5: Permission denied',
                'FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 2/5: Permission denied',
                'FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 3/5: Permission denied',
                'FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 4/5: Permission denied',
                'FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 5/5: Permission denied',
                sprintf(
                    'FilesystemKernelCacheClearer: Folder cache %s still present even after 5 manual removals',
                    $this->tempCacheDir
                ),
            ],
            $errorMessages
        );
    }

    public function testClearKernelCacheRetriesAndSucceedsOnceDirectoryIsRemoved(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $filesystem = $this->createMock(Filesystem::class);
        $kernel = $this->createMock(AppKernel::class);
        $kernel->method('getCacheDir')->willReturn($this->tempCacheDir);

        $attempt = 0;
        $filesystem->expects($this->exactly(2))
            ->method('remove')
            ->with($this->tempCacheDir)
            ->willReturnCallback(function (string $dir) use (&$attempt): void {
                ++$attempt;
                if ($attempt === 1) {
                    throw new RuntimeException('Temporary lock');
                }

                rmdir($dir);
            });

        $logger->expects($this->once())
            ->method('error')
            ->with('FilesystemKernelCacheClearer: Error while trying removing cache folder on trial 1/5: Temporary lock');

        $logger->expects($this->once())
            ->method('info')
            ->with(sprintf('FilesystemKernelCacheClearer: Cache folder %s successfully cleared manually', $this->tempCacheDir));

        $clearer = new FilesystemKernelCacheClearer($logger, $filesystem);

        $this->assertTrue($clearer->clearKernelCache($kernel, 'prod'));
    }
}

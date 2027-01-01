<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\Tests\Unit\Adapter\Cache\Clearer\Symfony;

use AdminKernel;
use AppKernel;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\Symfony\ApplicationKernelCacheClearer;
use Psr\Log\NullLogger;

final class ApplicationKernelCacheClearerTest extends TestCase
{
    public function testClearKernelCacheUsesFreshKernelsForWarmUp(): void
    {
        $inputKernel = $this->createMock(AdminKernel::class);
        $events = [];
        $clearedKernels = [];
        $warmedKernels = [];

        $clearer = new class(new NullLogger(), $events, $clearedKernels, $warmedKernels, $this) extends ApplicationKernelCacheClearer {
            /** @var array<int, string> */
            private array $events;

            /** @var array<string, AppKernel> */
            private array $clearedKernels;

            /** @var array<string, AppKernel> */
            private array $warmedKernels;

            private TestCase $testCase;

            /**
             * @param array<int, string> $events
             * @param array<string, AppKernel> $clearedKernels
             * @param array<string, AppKernel> $warmedKernels
             */
            public function __construct(
                NullLogger $logger,
                array &$events,
                array &$clearedKernels,
                array &$warmedKernels,
                TestCase $testCase,
            ) {
                parent::__construct($logger);
                $this->events = &$events;
                $this->clearedKernels = &$clearedKernels;
                $this->warmedKernels = &$warmedKernels;
                $this->testCase = $testCase;
            }

            protected function buildKernel(AppKernel $kernel, string $environment, bool $debugMode): AppKernel
            {
                $label = $debugMode ? 'debug' : 'nodebug';
                $this->events[] = 'build:' . $label;

                $mock = $this->testCase->getMockBuilder(AdminKernel::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods(['isDebug', 'getEnvironment', 'shutdown'])
                    ->getMock();
                $mock->method('isDebug')->willReturn($debugMode);
                $mock->method('getEnvironment')->willReturn($environment);
                $mock->method('shutdown')->willReturnCallback(function () use ($label): void {
                    $this->events[] = 'shutdown:' . $label;
                });

                return $mock;
            }

            protected function clearCache(AppKernel $kernel): bool
            {
                $label = $kernel->isDebug() ? 'debug' : 'nodebug';
                $this->events[] = 'clear:' . $label;
                $this->clearedKernels[$label] = $kernel;

                return true;
            }

            protected function warmUpCache(AppKernel $kernel): bool
            {
                $label = $kernel->isDebug() ? 'debug' : 'nodebug';
                $this->events[] = 'warmup:' . $label;
                $this->warmedKernels[$label] = $kernel;

                return true;
            }
        };

        $this->assertTrue($clearer->clearKernelCache($inputKernel, 'prod'));

        $this->assertArrayHasKey('debug', $clearedKernels);
        $this->assertArrayHasKey('nodebug', $clearedKernels);
        $this->assertArrayHasKey('debug', $warmedKernels);
        $this->assertArrayHasKey('nodebug', $warmedKernels);

        $this->assertNotSame(
            $clearedKernels['debug'],
            $warmedKernels['debug'],
            'Debug kernel used for warmUpCache() must be a fresh instance distinct from the one used for clearCache().'
        );
        $this->assertNotSame(
            $clearedKernels['nodebug'],
            $warmedKernels['nodebug'],
            'Non-debug kernel used for warmUpCache() must be a fresh instance distinct from the one used for clearCache().'
        );

        $this->assertContains('shutdown:debug', $events);
        $this->assertContains('shutdown:nodebug', $events);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Cache\Clearer\Symfony;

use AppKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\Symfony\ExecKernelCacheClearer;
use Psr\Log\LoggerInterface;

class ExecKernelCacheClearerTest extends TestCase
{
    #[DataProvider('provideDisabledFunctionsLists')]
    public function testClearKernelCacheDetectsDisabledExec(string $disabledFunctions, bool $expectedDisabled): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $kernel = $this->createMock(AppKernel::class);
        $kernel->method('getAppId')->willReturn('admin');

        if ($expectedDisabled) {
            $logger->expects($this->once())
                ->method('warning')
                ->with('ExecKernelCacheClearer: Could not clear cache for admin env prod because exec function is disabled');
        } else {
            $logger->expects($this->never())->method('warning');
        }

        $clearer = new class($logger, $disabledFunctions) extends ExecKernelCacheClearer {
            /**
             * @var list<array{command: string, successMessage: string}>
             */
            public array $executedCommands = [];

            public function __construct(
                LoggerInterface $logger,
                private readonly string $disabledFunctions,
            ) {
                parent::__construct($logger);
            }

            protected function getDisabledFunctions(): string
            {
                return $this->disabledFunctions;
            }

            protected function execCommand(AppKernel $kernel, string $command, string $successMessage, $errorMessage): bool
            {
                $this->executedCommands[] = [
                    'command' => $command,
                    'successMessage' => $successMessage,
                ];

                return true;
            }
        };

        $result = $clearer->clearKernelCache($kernel, 'prod');

        if ($expectedDisabled) {
            $this->assertFalse($result);
            $this->assertSame([], $clearer->executedCommands);
        } else {
            $this->assertTrue($result);
            $this->assertCount(2, $clearer->executedCommands);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function provideDisabledFunctionsLists(): iterable
    {
        yield 'empty disable_functions' => ['', false];
        yield 'exec alone' => ['exec', true];
        yield 'exec with spaces after commas' => ['pcntl_alarm, exec, passthru', true];
        yield 'exec with tabs and surrounding spaces' => ["pcntl_alarm,\texec , passthru", true];
        yield 'exec in uppercase' => ['pcntl_alarm, EXEC, system', true];
        yield 'only shell_exec disabled' => ['shell_exec, passthru, system', false];
        yield 'similar function names only' => ['custom_exec, exec_helper', false];
    }

    public function testClearCacheFormatsSuccessMessageWithAppIdBeforeEnv(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $kernel = $this->createMock(AppKernel::class);
        $kernel->method('getAppId')->willReturn('admin');

        $clearer = new class($logger) extends ExecKernelCacheClearer {
            /**
             * @var list<string>
             */
            public array $successMessages = [];

            protected function getDisabledFunctions(): string
            {
                return '';
            }

            protected function execCommand(AppKernel $kernel, string $command, string $successMessage, $errorMessage): bool
            {
                $this->successMessages[] = sprintf($successMessage, $kernel->getAppId());

                return true;
            }
        };

        $this->assertTrue($clearer->clearKernelCache($kernel, 'prod'));
        $this->assertSame(
            [
                'ExecKernelCacheClearer: Successfully cleared cache for admin env prod',
                'ExecKernelCacheClearer: Successfully warmed up cache for admin env prod',
            ],
            $clearer->successMessages
        );
    }

    public function testBuildCommandLineEscapesProjectDirWithSpaces(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $kernel = $this->createMock(AppKernel::class);
        $kernel->method('getProjectDir')->willReturn('/var/www/my shop');

        $clearer = new class($logger) extends ExecKernelCacheClearer {
            public function exposeBuildCommandLine(AppKernel $kernel, string $command): string
            {
                return $this->buildCommandLine($kernel, $command);
            }
        };

        $commandLine = $clearer->exposeBuildCommandLine($kernel, 'cache:clear --no-warmup');

        $this->assertSame(
            'php -d memory_limit=-1 ' . escapeshellarg('/var/www/my shop/bin/console') . ' cache:clear --no-warmup',
            $commandLine
        );
    }
}

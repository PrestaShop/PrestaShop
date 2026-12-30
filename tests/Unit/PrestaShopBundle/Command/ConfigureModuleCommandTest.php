<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Command;

use Context;
use Employee;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\LegacyContextLoader;
use PrestaShop\PrestaShop\Adapter\Module\Configuration\ModuleSelfConfigurator;
use PrestaShop\PrestaShop\Adapter\Shop\Context as ShopContext;
use PrestaShop\PrestaShop\Core\Cache\Clearer\BatchCacheClearSchedulerInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShopBundle\Command\ConfigureModuleCommand;
use PrestaShopBundle\Service\Command\ModuleActionProcess;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\FormatterHelper;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class ConfigureModuleCommandTest extends TestCase
{
    public function testDefaultContextIsAllShops(): void
    {
        $configurator = $this->configurator();
        $configurator->method('validate')->willReturn([]);
        $configurator->method('configure')->willReturn(true);
        [, , , , $shopContext] = $this->dependencies();
        $shopContext->expects($this->once())->method('setAllContext')->with(null);

        $this->assertSame(Command::SUCCESS, $this->tester($configurator, $shopContext)->execute(['modules' => ['first']]));
    }

    public function testExplicitShopGroupContextIsPreserved(): void
    {
        $configurator = $this->configurator();
        $configurator->method('validate')->willReturn([]);
        $configurator->method('configure')->willReturn(true);
        [, , , , $shopContext] = $this->dependencies();
        $shopContext->expects($this->never())->method('setAllContext');

        $command = $this->command($configurator, $shopContext);
        $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL);
        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first'], '--id_shop_group' => 2]));
    }

    public function testSingleModuleWithoutExplicitFile(): void
    {
        $configurator = $this->configurator();
        $configurator->expects($this->once())->method('module')->with('first');
        $configurator->expects($this->never())->method('file');
        $configurator->method('validate')->willReturn([]);
        $configurator->method('configure')->willReturn(true);

        $tester = $this->tester($configurator);
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
        $this->assertStringContainsString('first', $tester->getDisplay());
    }

    public function testSingleModuleWithExplicitFile(): void
    {
        $configurator = $this->configurator();
        $configurator->expects($this->once())->method('file')->with('/tmp/first.yml');
        $configurator->method('validate')->willReturn([]);
        $configurator->method('configure')->willReturn(true);

        $this->assertSame(Command::SUCCESS, $this->tester($configurator)->execute([
            'modules' => ['first'], '--config-file' => ['/tmp/first.yml'],
        ]));
    }

    /** @dataProvider invalidFilesProvider */
    public function testInvalidFileOptions(array $modules, array $files, string $expectedMessage): void
    {
        $configurator = $this->configurator();
        $configurator->expects($this->never())->method('validate');
        $tester = $this->tester($configurator);

        $this->assertSame(Command::INVALID, $tester->execute([
            'modules' => $modules, '--config-file' => $files,
        ]));
        $this->assertStringContainsString($expectedMessage, $tester->getDisplay());
    }

    public static function invalidFilesProvider(): iterable
    {
        yield 'missing module prefix in bulk' => [['first', 'second'], ['/tmp/first.yml'], 'When configuring multiple modules'];
        yield 'empty module name' => [['first', 'second'], [':/tmp/first.yml'], 'Invalid --config-file value'];
        yield 'empty path' => [['first', 'second'], ['first:'], 'Invalid --config-file value'];
        yield 'unknown module' => [['first', 'second'], ['other:/tmp/other.yml'], 'unknown module'];
        yield 'duplicate module' => [['first', 'second'], ['first:/tmp/one.yml', 'first:/tmp/two.yml'], 'already been provided'];
    }

    public function testValidationFailureIdentifiesModule(): void
    {
        $configurator = $this->configurator();
        $configurator->method('validate')->willReturn(['invalid setting']);
        $configurator->expects($this->never())->method('configure');

        $tester = $this->tester($configurator);
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken']]));
        $this->assertStringContainsString('failed for module broken', $tester->getDisplay());
        $this->assertStringContainsString('invalid setting', $tester->getDisplay());
    }

    public function testConfigureFailureReturnsFailure(): void
    {
        $configurator = $this->configurator();
        $configurator->method('validate')->willReturn([]);
        $configurator->method('configure')->willReturn(false);
        $tester = $this->tester($configurator);
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken']]));
        $this->assertStringContainsString('Cannot configure module broken', $tester->getDisplay());
    }

    public function testExceptionIdentifiesModule(): void
    {
        $configurator = $this->configurator();
        $configurator->method('validate')->willThrowException(new RuntimeException('test exception'));
        $tester = $this->tester($configurator);
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken']]));
        $this->assertStringContainsString('Cannot configure module broken', $tester->getDisplay());
    }

    public function testBulkConfigurationIsolatesIdenticalPhpClassesAndContinuesAfterAFailure(): void
    {
        $filesystem = new Filesystem();
        $scratch = $filesystem->tempnam(sys_get_temp_dir(), 'ps_configure_');
        $directory = $scratch . '_fixtures';
        try {
            foreach (['first', 'last'] as $name) {
                $filesystem->dumpFile($directory . '/' . $name . '/config.yml', "php:\n  - file: BulkQaSetup.php\n");
                $filesystem->dumpFile($directory . '/' . $name . '/BulkQaSetup.php', sprintf(
                    '<?php class BulkQaSetup { public function run($module, array $params): void { echo "%s executed for " . $module->get("name") . PHP_EOL; } }',
                    $name
                ));
            }

            $configurator = $this->configurator();
            $configurator->expects($this->never())->method('module');
            $command = $this->command($configurator);
            $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL);
            $tester = new CommandTester($command);
            $this->assertSame(Command::FAILURE, $tester->execute([
                'modules' => ['first', 'broken', 'last', 'default'],
                '--config-file' => ['last:' . $directory . '/last/config.yml', 'broken:' . $directory . '/missing.yml', 'first:' . $directory . '/first/config.yml'],
                '--id_shop_group' => 2,
            ], ['capture_stderr_separately' => true]));
            $this->assertSame(
                "first executed for first\nConfiguration successfully applied to module first.\n"
                . "last executed for last\nConfiguration successfully applied to module last.\n"
                . "Configuration successfully applied to module default.\n",
                $tester->getDisplay(true)
            );
            $this->assertStringContainsString('Cannot configure module broken.', $tester->getErrorOutput());
        } finally {
            $filesystem->remove([$scratch, $directory]);
        }
    }

    private function configurator(): ModuleSelfConfigurator&MockObject
    {
        return $this->getMockBuilder(ModuleSelfConfigurator::class)->disableOriginalConstructor()->getMock();
    }

    private function tester(
        ModuleSelfConfigurator $configurator,
        ?ShopContext $shopContext = null,
        ?LegacyContextLoader $legacyContextLoader = null,
    ): CommandTester {
        $command = $this->command($configurator, $shopContext, $legacyContextLoader);

        return new CommandTester($command);
    }

    private function command(
        ModuleSelfConfigurator $configurator,
        ?ShopContext $shopContext = null,
        ?LegacyContextLoader $legacyContextLoader = null,
    ): ConfigureModuleCommand {
        [$translator, $context, $preparer, $configuration, $defaultShopContext, $defaultLegacyContextLoader] = $this->dependencies();
        $cacheClearer = $this->createMock(BatchCacheClearSchedulerInterface::class);
        $cacheClearer->method('scheduleForBatch')->willReturn(true);
        $process = new ModuleActionProcess(__DIR__ . '/Fixtures/module-configure-console.php', $cacheClearer, $translator);
        $command = new ConfigureModuleCommand($translator, $context, $preparer, $configuration, $shopContext ?? $defaultShopContext, $legacyContextLoader ?? $defaultLegacyContextLoader, $configurator, $process);
        $command->setHelperSet(new HelperSet([new FormatterHelper()]));

        return $command;
    }

    private function dependencies(): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $message, array $parameters = []): string => strtr($message, $parameters)
        );

        $legacyContext = $this->getMockBuilder(LegacyContext::class)->disableOriginalConstructor()->getMock();
        $context = (new ReflectionClass(Context::class))->newInstanceWithoutConstructor();
        $context->employee = (new ReflectionClass(Employee::class))->newInstanceWithoutConstructor();
        $legacyContext->method('getContext')->willReturn($context);

        $preparer = $this->getMockBuilder(ContextBuilderPreparer::class)->disableOriginalConstructor()->getMock();
        $configuration = $this->getMockBuilder(Configuration::class)->disableOriginalConstructor()->getMock();
        $configuration->method('get')->willReturnCallback(static fn (string $key) => $key === 'PS_LANG_DEFAULT' ? 1 : 0);
        $shopContext = $this->getMockBuilder(ShopContext::class)->disableOriginalConstructor()->getMock();
        $legacyContextLoader = $this->getMockBuilder(LegacyContextLoader::class)->disableOriginalConstructor()->getMock();

        return [$translator, $legacyContext, $preparer, $configuration, $shopContext, $legacyContextLoader];
    }
}

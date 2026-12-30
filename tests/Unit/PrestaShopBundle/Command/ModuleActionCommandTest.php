<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Command;

use Context;
use Employee;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\LegacyContextLoader;
use PrestaShop\PrestaShop\Adapter\Shop\Context as ShopContext;
use PrestaShop\PrestaShop\Core\Cache\Clearer\BatchCacheClearSchedulerInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShopBundle\Command\DeleteModuleCommand;
use PrestaShopBundle\Command\DisableModuleCommand;
use PrestaShopBundle\Command\EnableModuleCommand;
use PrestaShopBundle\Command\InstallModuleCommand;
use PrestaShopBundle\Command\ResetModuleCommand;
use PrestaShopBundle\Command\UninstallModuleCommand;
use PrestaShopBundle\Command\UpgradeModuleCommand;
use PrestaShopBundle\Service\Command\ModuleActionProcess;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\FormatterHelper;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;

class ModuleActionCommandTest extends TestCase
{
    public function testDefaultContextIsAllShops(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $shopContext->expects($this->once())->method('setAllContext')->with(null);
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('install')->willReturn(true);

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
    }

    public function testAnonymousEmployeeContextIsLoadedWhenMissing(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies(false);
        $legacyContextLoader->expects($this->once())->method('loadEmployeeContext')->with();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('install')->willReturn(true);

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
    }

    public function testExistingEmployeeContextIsPreserved(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $employee = $context->getContext()->employee;
        $legacyContextLoader->expects($this->never())->method('loadEmployeeContext');
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('install')->willReturn(true);

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
        $this->assertSame($employee, $context->getContext()->employee);
    }

    /** @dataProvider explicitShopContextOptionsProvider */
    public function testExplicitShopContextIsPreserved(string $option): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $shopContext->expects($this->never())->method('setAllContext');
        $constraint = $option === 'id_shop' ? ShopConstraint::shop(2) : ShopConstraint::shopGroup(2);
        $shopContext->method('getShopConstraint')->willReturn($constraint);
        $configuration->expects($this->exactly(2))->method('get')->with(
            $this->logicalOr('PS_LANG_DEFAULT', 'PS_DISABLE_MODULE_OVERRIDES'),
            null,
            $this->identicalTo($constraint),
        );
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('install')->willReturn(true);

        $command = new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager);
        $command->addOption($option, null, InputOption::VALUE_OPTIONAL);
        $tester = $this->createCommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first'], '--' . $option => 2, '--skip-overrides' => true]));
    }

    public static function explicitShopContextOptionsProvider(): iterable
    {
        yield 'shop' => ['id_shop'];
        yield 'shop group' => ['id_shop_group'];
    }

    /** @dataProvider shopContextOptionsProvider */
    public function testShopContextOptionWithoutValueIsRejected(string $option, ?string $value): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $command = new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager);
        $command->addOption($option, null, InputOption::VALUE_OPTIONAL);
        $tester = $this->createCommandTester($command);

        $this->assertSame(Command::INVALID, $tester->execute(['modules' => ['first'], '--' . $option => $value]));
        $this->assertStringContainsString('options require a value', $tester->getDisplay());
    }

    public static function shopContextOptionsProvider(): iterable
    {
        yield 'shop without value' => ['id_shop', null];
        yield 'shop with empty value' => ['id_shop', ''];
        yield 'shop group without value' => ['id_shop_group', null];
        yield 'shop group with empty value' => ['id_shop_group', ''];
    }

    /** @dataProvider globalActionsProvider */
    public function testGlobalActionsRejectExplicitShopContext(string $commandClass): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $command = new $commandClass($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager);
        $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL);
        $tester = $this->createCommandTester($command);

        $this->assertSame(Command::INVALID, $tester->execute(['modules' => ['first'], '--id_shop_group' => 2]));
        $this->assertStringContainsString('does not support --id_shop or --id_shop_group', $tester->getDisplay());
    }

    public static function globalActionsProvider(): iterable
    {
        yield 'uninstall' => [UninstallModuleCommand::class];
        yield 'reset' => [ResetModuleCommand::class];
        yield 'upgrade' => [UpgradeModuleCommand::class];
        yield 'delete' => [DeleteModuleCommand::class];
    }

    public function testInstallOneModule(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->expects($this->once())->method('install')->with('first')->willReturn(true);

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
        $this->assertStringContainsString('first', $tester->getDisplay());
    }

    public function testBulkActionContinuesAfterFailure(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $seen = [];
        $manager->method('install')->willReturnCallback(static function (string $module) use (&$seen): bool {
            $seen[] = $module;

            return $module !== 'broken';
        });
        $manager->method('getError')->willReturn('failed');

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['first', 'broken', 'last']]));
        $this->assertSame(['first', 'broken', 'last'], $seen);
        foreach (['first', 'broken', 'last'] as $name) {
            $this->assertStringContainsString($name, $tester->getDisplay());
        }
    }

    public function testBulkActionContinuesAfterException(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $seen = [];
        $manager->method('install')->willReturnCallback(static function (string $module) use (&$seen): bool {
            $seen[] = $module;
            if ($module === 'broken') {
                throw new RuntimeException('expected failure');
            }

            return true;
        });

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken', 'last']]));
        $this->assertSame(['broken', 'last'], $seen);
        $this->assertStringContainsString('expected failure', $tester->getDisplay());
    }

    public function testSkipOverridesIsRestoredAfterAction(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $changes = [];
        $configuration->expects($this->exactly(2))->method('setTemporary')
            ->willReturnCallback(static function (string $key, $value) use (&$changes): void {
                $changes[] = [$key, $value];
            });
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('disable')->willReturn(true);

        $tester = $this->createCommandTester(new DisableModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first'], '--skip-overrides' => true]));
        $this->assertSame([
            ['PS_DISABLE_MODULE_OVERRIDES', 1],
            ['PS_DISABLE_MODULE_OVERRIDES', 0],
        ], $changes);
    }

    /** @dataProvider moduleActionsProvider */
    public function testEachConcreteCommandCallsItsMatchingManagerAction(string $commandClass, string $action): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->expects($this->once())->method($action)->with('first')->willReturn(true);

        $tester = $this->createCommandTester(new $commandClass($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first']]));
        $this->assertStringContainsString('first', $tester->getDisplay());
    }

    public static function moduleActionsProvider(): iterable
    {
        yield 'install' => [InstallModuleCommand::class, 'install'];
        yield 'uninstall' => [UninstallModuleCommand::class, 'uninstall'];
        yield 'enable' => [EnableModuleCommand::class, 'enable'];
        yield 'disable' => [DisableModuleCommand::class, 'disable'];
        yield 'reset' => [ResetModuleCommand::class, 'reset'];
        yield 'upgrade' => [UpgradeModuleCommand::class, 'upgrade'];
        yield 'delete' => [DeleteModuleCommand::class, 'delete'];
    }

    /**
     * @dataProvider zipCommandClasses
     */
    public function testBulkUpgradeRunsEachModuleInASeparateProcessAndContinuesAfterAFailure(string $commandClass): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->createMock(ModuleManager::class);
        $manager->expects($this->never())->method('install');
        $manager->expects($this->never())->method('upgrade');
        $cacheClearer = $this->createMock(BatchCacheClearSchedulerInterface::class);
        $command = new $commandClass(
            $translator,
            $context,
            $preparer,
            $configuration,
            $shopContext,
            $legacyContextLoader,
            $manager,
            moduleActionProcess: new ModuleActionProcess(__DIR__ . '/Fixtures/module-upgrade-console.php', $cacheClearer, $translator),
        );
        $tester = $this->createCommandTester($command);
        $cacheClearer->expects($this->once())->method('scheduleForBatch')->willReturnCallback(function () use ($tester): bool {
            $this->assertSame('', $tester->getDisplay());

            return true;
        });
        $input = ['modules' => ['first', 'broken', 'last'], '--skip-overrides' => true];
        if ($commandClass === InstallModuleCommand::class) {
            $manager->expects($this->exactly(2))->method('isInstalled')->willReturnMap([['first', false], ['broken', true]]);
            $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL);
            $input['--id_shop_group'] = '2';
        }

        $this->assertSame(Command::FAILURE, $tester->execute(
            $input,
            ['capture_stderr_separately' => true],
        ));
        $this->assertSame("first upgraded\nlast upgraded\n", $tester->getDisplay(true));
        $this->assertSame('broken upgrade failed', trim($tester->getErrorOutput()));
    }

    /**
     * @dataProvider zipCommandClasses
     */
    public function testBulkZipSourcesAreMatchedByModuleName(string $commandClass): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->createMock(ModuleManager::class);
        $manager->expects($this->never())->method('install');
        $manager->expects($this->never())->method('upgrade');
        $cacheClearer = $this->createMock(BatchCacheClearSchedulerInterface::class);
        $cacheClearer->expects($this->once())->method('scheduleForBatch')->willReturn(true);
        $command = new $commandClass(
            $translator,
            $context,
            $preparer,
            $configuration,
            $shopContext,
            $legacyContextLoader,
            $manager,
            moduleActionProcess: new ModuleActionProcess(__DIR__ . '/Fixtures/module-upgrade-console.php', $cacheClearer, $translator),
        );
        $tester = $this->createCommandTester($command);

        $input = [
            'modules' => ['first', 'ordinary', 'last'],
            '--from-zip' => ['last:https://example.com/last.zip', 'first:D:/my archives/first.zip'],
            '--skip-overrides' => true,
        ];
        if ($commandClass === InstallModuleCommand::class) {
            $command->addOption('id_shop_group', null, InputOption::VALUE_OPTIONAL);
            $shopContext->expects($this->never())->method('setAllContext');
            $input['--id_shop_group'] = '2';
        }

        $this->assertSame(Command::SUCCESS, $tester->execute($input));
        $this->assertSame(
            "first upgraded from D:/my archives/first.zip\nordinary upgraded\nlast upgraded from https://example.com/last.zip\n",
            $tester->getDisplay(true)
        );
    }

    public function testBulkUpgradeDoesNotStartWhenCacheClearCannotBeScheduled(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $cacheClearer = $this->createMock(BatchCacheClearSchedulerInterface::class);
        $cacheClearer->expects($this->once())->method('scheduleForBatch')->willReturn(false);
        $command = new UpgradeModuleCommand(
            $translator,
            $context,
            $preparer,
            $configuration,
            $shopContext,
            $legacyContextLoader,
            $this->createMock(ModuleManager::class),
            moduleActionProcess: new ModuleActionProcess(__DIR__ . '/Fixtures/module-upgrade-console.php', $cacheClearer, $translator),
        );
        $tester = $this->createCommandTester($command);

        $this->assertSame(Command::FAILURE, $tester->execute(
            ['modules' => ['first', 'last'], '--skip-overrides' => true],
            ['capture_stderr_separately' => true],
        ));
        $this->assertSame('', $tester->getDisplay());
        $this->assertMatchesRegularExpression('/No\s+module\s+actions\s+were\s+started\./', $tester->getErrorOutput());
    }

    public static function zipCommandClasses(): iterable
    {
        yield 'install' => [InstallModuleCommand::class];
        yield 'upgrade' => [UpgradeModuleCommand::class];
    }

    public function testBulkActionSuccess(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $seen = [];
        $manager->method('install')->willReturnCallback(static function (string $module) use (&$seen): bool {
            $seen[] = $module;

            return true;
        });

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::SUCCESS, $tester->execute(['modules' => ['first', 'second']]));
        $this->assertSame(['first', 'second'], $seen);
        $this->assertStringContainsString('first', $tester->getDisplay());
        $this->assertStringContainsString('second', $tester->getDisplay());
    }

    public function testSkipOverridesIsRestoredAfterException(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $changes = [];
        $configuration->expects($this->exactly(2))->method('setTemporary')
            ->willReturnCallback(static function (string $key, $value) use (&$changes): void {
                $changes[] = [$key, $value];
            });
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('disable')->willThrowException(new RuntimeException('expected failure'));

        $tester = $this->createCommandTester(new DisableModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken'], '--skip-overrides' => true]));
        $this->assertSame([
            ['PS_DISABLE_MODULE_OVERRIDES', 1],
            ['PS_DISABLE_MODULE_OVERRIDES', 0],
        ], $changes);
        $this->assertStringContainsString('expected failure', $tester->getDisplay());
    }

    public function testManagerErrorIsShownForFailedModule(): void
    {
        [$translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader] = $this->dependencies();
        $manager = $this->getMockBuilder(ModuleManager::class)->disableOriginalConstructor()->getMock();
        $manager->method('install')->willReturn(false);
        $manager->expects($this->once())->method('getError')->with('broken')->willReturn('manager error details');

        $tester = $this->createCommandTester(new InstallModuleCommand($translator, $context, $preparer, $configuration, $shopContext, $legacyContextLoader, $manager));
        $this->assertSame(Command::FAILURE, $tester->execute(['modules' => ['broken']]));
        $this->assertStringContainsString('broken', $tester->getDisplay());
        $this->assertStringContainsString('manager error details', $tester->getDisplay());
    }

    private function createCommandTester(Command $command): CommandTester
    {
        $command->setHelperSet(new HelperSet([new FormatterHelper()]));

        return new CommandTester($command);
    }

    private function dependencies(bool $withEmployee = true): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $message, array $parameters = []): string => strtr($message, $parameters)
        );

        $legacyContext = $this->getMockBuilder(LegacyContext::class)->disableOriginalConstructor()->getMock();
        $context = (new ReflectionClass(Context::class))->newInstanceWithoutConstructor();
        if ($withEmployee) {
            $context->employee = (new ReflectionClass(Employee::class))->newInstanceWithoutConstructor();
        }
        $legacyContext->method('getContext')->willReturn($context);

        $preparer = $this->getMockBuilder(ContextBuilderPreparer::class)->disableOriginalConstructor()->getMock();
        $configuration = $this->getMockBuilder(Configuration::class)->disableOriginalConstructor()->getMock();
        $configuration->method('get')->willReturnCallback(static fn (string $key) => $key === 'PS_LANG_DEFAULT' ? 1 : 0);
        $shopContext = $this->getMockBuilder(ShopContext::class)->disableOriginalConstructor()->getMock();
        $legacyContextLoader = $this->getMockBuilder(LegacyContextLoader::class)->disableOriginalConstructor()->getMock();

        return [$translator, $legacyContext, $preparer, $configuration, $shopContext, $legacyContextLoader];
    }
}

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
use PrestaShop\PrestaShop\Adapter\Shop\Context as ShopContext;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Module\Query\GetModuleInfos;
use PrestaShop\PrestaShop\Core\Domain\Module\QueryResult\ModuleInfos;
use PrestaShopBundle\Command\ModuleStatusCommand;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleRuntimeException;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Translation\IdentityTranslator;

class ModuleStatusCommandTest extends TestCase
{
    private CommandBusInterface&MockObject $queryBus;
    private ShopContext&MockObject $shopContext;
    private LegacyContextLoader&MockObject $contextLoader;
    private Context $context;
    private ModuleStatusCommand $command;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(CommandBusInterface::class);
        $this->shopContext = $this->createMock(ShopContext::class);
        $this->contextLoader = $this->createMock(LegacyContextLoader::class);
        $this->context = new Context();
        $this->context->employee = $this->createMock(Employee::class);
        $legacyContext = $this->createMock(LegacyContext::class);
        $legacyContext->method('getContext')->willReturn($this->context);
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->with('PS_LANG_DEFAULT')->willReturn(1);
        $preparer = $this->createMock(ContextBuilderPreparer::class);
        $preparer->expects($this->atMost(1))->method('prepareLanguageId')->with(1);
        $this->command = new ModuleStatusCommand(
            new IdentityTranslator(),
            $legacyContext,
            $preparer,
            $configuration,
            $this->shopContext,
            $this->contextLoader,
            $this->queryBus,
        );
        $this->command->setApplication(new Application());
        $this->tester = new CommandTester($this->command);
    }

    public function testSingleModuleTableMatchesLegacyLayout(): void
    {
        $this->expectModule(new ModuleInfos(42, 'ps_banner', '2.1', '2.0', true, true));
        $this->assertSame(Command::SUCCESS, $this->tester->execute(['modules' => ['ps_banner']]));
        $this->assertSame(
            "+---------------------+-----------+\n"
            . "| Technical name      | ps_banner |\n"
            . "| Module ID           | 42        |\n"
            . "| Installed           | yes       |\n"
            . "| Enabled             | yes       |\n"
            . "| Version (disk)      | 2.1       |\n"
            . "| Version (installed) | 2.0       |\n"
            . "+---------------------+-----------+\n",
            $this->tester->getDisplay(true)
        );
    }

    public function testUninstalledModuleHasDashesAndSucceeds(): void
    {
        $this->expectModule(new ModuleInfos(null, 'ps_banner', '2.1', null, false, false));
        $this->assertSame(Command::SUCCESS, $this->tester->execute(['modules' => ['ps_banner']]));
        $display = $this->tester->getDisplay();
        $this->assertMatchesRegularExpression('/Module ID\s+\|\s+-/', $display);
        $this->assertMatchesRegularExpression('/Installed\s+\|\s+no/', $display);
        $this->assertMatchesRegularExpression('/Enabled\s+\|\s+no/', $display);
        $this->assertMatchesRegularExpression('/Version \(installed\)\s+\|\s+-/', $display);
    }

    public function testDisabledModuleJsonIsASingleObjectWithLegacyTypes(): void
    {
        $this->expectModule(new ModuleInfos(42, 'ps_banner', '2.1', '2.0', false, true));
        $this->assertSame(Command::SUCCESS, $this->tester->execute(['modules' => ['ps_banner'], '--json' => true]));
        $this->assertSame([
            'technical_name' => 'ps_banner',
            'module_id' => 42,
            'installed' => true,
            'enabled' => false,
            'version' => '2.1',
            'installed_version' => '2.0',
        ], json_decode($this->tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testUninstalledModuleJsonPreservesNulls(): void
    {
        $this->expectModule(new ModuleInfos(null, 'ps_banner', '2.1', null, false, false));
        $this->assertSame(Command::SUCCESS, $this->tester->execute(['modules' => ['ps_banner'], '--json' => true]));
        $result = json_decode($this->tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($result['module_id']);
        $this->assertNull($result['installed_version']);
        $this->assertFalse($result['installed']);
    }

    /**
     * @dataProvider outputModes
     */
    public function testMissingSingleModuleKeepsLegacyError(bool $json): void
    {
        $this->queryBus->method('handle')->willThrowException(new ModuleNotFoundException());
        $this->assertSame(Command::FAILURE, $this->tester->execute(
            ['modules' => ['missing'], '--json' => $json],
            ['capture_stderr_separately' => true]
        ));
        $this->assertStringContainsString('Module missing was not found on disk.', $this->tester->getDisplay());
        $this->assertSame('', $this->tester->getErrorOutput());
    }

    public static function outputModes(): iterable
    {
        yield 'table' => [false];
        yield 'json' => [true];
    }

    public function testUnexpectedSingleModuleExceptionIsPropagated(): void
    {
        $this->queryBus->method('handle')->willThrowException(new RuntimeException('broken module'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('broken module');
        $this->tester->execute(['modules' => ['ps_banner']]);
    }

    /**
     * @dataProvider outputModes
     */
    public function testBulkContinuesAfterMissingModuleAndUnexpectedException(bool $json): void
    {
        $this->queryBus->expects($this->exactly(4))->method('handle')->willReturnCallback(
            static function (GetModuleInfos $query): ModuleInfos {
                $name = $query->getTechnicalName()->getValue();
                if ($name === 'missing') {
                    throw new ModuleNotFoundException();
                }
                if ($name === 'broken') {
                    throw new RuntimeException('broken module');
                }

                return new ModuleInfos(42, $name, '2.1', '2.0', true, true);
            }
        );
        $this->assertSame(Command::FAILURE, $this->tester->execute(
            ['modules' => ['first', 'missing', 'broken', 'last'], '--json' => $json],
            ['capture_stderr_separately' => true]
        ));
        $stdout = $this->tester->getDisplay();
        $this->assertStringNotContainsString('not found', $stdout);
        $this->assertStringNotContainsString('broken module', $stdout);
        $this->assertStringContainsString('Module missing was not found on disk.', $this->tester->getErrorOutput());
        $this->assertStringContainsString('Cannot retrieve status of module broken. broken module', $this->tester->getErrorOutput());
        if ($json) {
            $this->assertSame(['first', 'last'], array_column(json_decode($stdout, true, 512, JSON_THROW_ON_ERROR), 'technical_name'));
        } else {
            $this->assertSame(2, substr_count($stdout, 'Technical name'));
            $this->assertStringContainsString('first', $stdout);
            $this->assertStringContainsString('last', $stdout);
        }
    }

    public function testBulkJsonIsAnEmptyArrayWhenAllModulesFail(): void
    {
        $this->queryBus->expects($this->exactly(2))->method('handle')->willThrowException(new ModuleNotFoundException());
        $this->assertSame(Command::FAILURE, $this->tester->execute(
            ['modules' => ['first', 'last'], '--json' => true],
            ['capture_stderr_separately' => true]
        ));
        $this->assertSame("[]\n", $this->tester->getDisplay(true));
    }

    public function testBulkJsonSuccessPreservesInputOrder(): void
    {
        $this->shopContext->expects($this->once())->method('setAllContext')->with(0);
        $this->queryBus->expects($this->exactly(2))->method('handle')->willReturnCallback(
            static fn (GetModuleInfos $query): ModuleInfos => new ModuleInfos(42, $query->getTechnicalName()->getValue(), '2.1', '2.0', false, true)
        );
        $this->assertSame(Command::SUCCESS, $this->tester->execute(
            ['modules' => ['last', 'first'], '--json' => true],
            ['capture_stderr_separately' => true]
        ));
        $this->assertSame(['last', 'first'], array_column(json_decode($this->tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR), 'technical_name'));
        $this->assertSame('', $this->tester->getErrorOutput());
    }

    public function testDefaultsToAllShops(): void
    {
        $this->shopContext->expects($this->once())->method('setAllContext')->with(0);
        $this->expectModule(new ModuleInfos(42, 'ps_banner', '2.1', '2.0', true, true));
        $this->tester->execute(['modules' => ['ps_banner']]);
    }

    /**
     * @dataProvider shopOptions
     */
    public function testExplicitShopContextIsPreserved(string $option): void
    {
        $this->command->addOption($option, null, InputOption::VALUE_OPTIONAL);
        $this->shopContext->expects($this->never())->method('setAllContext');
        $this->expectModule(new ModuleInfos(42, 'ps_banner', '2.1', '2.0', false, true));
        $this->assertSame(Command::SUCCESS, $this->tester->execute(['modules' => ['ps_banner'], '--' . $option => 2]));
        $this->assertMatchesRegularExpression('/Enabled\s+\|\s+no/', $this->tester->getDisplay());
    }

    /**
     * @dataProvider shopOptions
     */
    public function testShopOptionWithoutValueIsRejected(string $option): void
    {
        $this->command->addOption($option, null, InputOption::VALUE_OPTIONAL);
        $this->queryBus->expects($this->never())->method('handle');
        $this->assertSame(Command::INVALID, $this->tester->execute(['modules' => ['ps_banner'], '--' . $option => null]));
        $this->assertStringContainsString('require a value', $this->tester->getDisplay());
    }

    public static function shopOptions(): iterable
    {
        yield 'shop' => ['id_shop'];
        yield 'group' => ['id_shop_group'];
    }

    public function testMissingEmployeeContextIsLoaded(): void
    {
        $this->context->employee = null;
        $this->contextLoader->expects($this->once())->method('loadEmployeeContext');
        $this->expectModule(new ModuleInfos(42, 'ps_banner', '2.1', '2.0', true, true));
        $this->tester->execute(['modules' => ['ps_banner']]);
    }

    public function testAtLeastOneModuleIsRequired(): void
    {
        $this->queryBus->expects($this->never())->method('handle');
        $this->expectException(ConsoleRuntimeException::class);
        $this->tester->execute([]);
    }

    public function testInvalidBulkContextReportsOnlyOnStderr(): void
    {
        $this->command->addOption('id_shop', null, InputOption::VALUE_OPTIONAL);
        $this->queryBus->expects($this->never())->method('handle');
        $this->assertSame(Command::INVALID, $this->tester->execute(
            ['modules' => ['first', 'last'], '--json' => true, '--id_shop' => null],
            ['capture_stderr_separately' => true]
        ));
        $this->assertSame('', $this->tester->getDisplay());
        $this->assertStringContainsString('require a value', $this->tester->getErrorOutput());
    }

    private function expectModule(ModuleInfos $infos): void
    {
        $this->queryBus->expects($this->once())->method('handle')->with($this->callback(
            static fn (GetModuleInfos $query): bool => $query->getTechnicalName()->getValue() === $infos->getTechnicalName()
        ))->willReturn($infos);
    }
}

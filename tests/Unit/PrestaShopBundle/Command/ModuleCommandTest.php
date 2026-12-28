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
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\Module\Configuration\ModuleSelfConfigurator;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Module\Query\GetModuleInfos;
use PrestaShop\PrestaShop\Core\Domain\Module\QueryResult\ModuleInfos;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\ZipSourceHandler;
use PrestaShopBundle\Command\ModuleCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use ZipArchive;

class ModuleCommandTest extends TestCase
{
    private CommandBusInterface&MockObject $queryBus;
    private ModuleManager&MockObject $moduleManager;
    private HookManager&MockObject $hookManager;
    private CommandTester $tester;
    private string $workDir;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(CommandBusInterface::class);
        $this->moduleManager = $this->createMock(ModuleManager::class);
        $this->hookManager = $this->createMock(HookManager::class);
        $this->workDir = sys_get_temp_dir() . '/module_command_test_' . uniqid();
        mkdir($this->workDir . '/modules', 0777, true);

        $this->tester = $this->createTester();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->workDir);
    }

    public function testStatusDisplaysAnInstalledAndEnabledModule(): void
    {
        $this->expectQueryFor('ps_facetedsearch', new ModuleInfos(42, 'ps_facetedsearch', '3.16.1', '3.16.0', true, true));

        $exitCode = $this->tester->execute(['action' => 'status', 'module name' => 'ps_facetedsearch']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $display = $this->tester->getDisplay();
        $this->assertStringContainsString('ps_facetedsearch', $display);
        $this->assertMatchesRegularExpression('/Installed\s+\|\s+yes/', $display);
        $this->assertMatchesRegularExpression('/Enabled\s+\|\s+yes/', $display);
        $this->assertMatchesRegularExpression('/Version \(disk\)\s+\|\s+3\.16\.1/', $display);
        $this->assertMatchesRegularExpression('/Version \(installed\)\s+\|\s+3\.16\.0/', $display);
    }

    public function testStatusDisplaysDashesForAModuleOnDiskButNotInstalled(): void
    {
        $this->expectQueryFor('ps_checkout', new ModuleInfos(null, 'ps_checkout', '2.0.0', null, false, false));

        $exitCode = $this->tester->execute(['action' => 'status', 'module name' => 'ps_checkout']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $display = $this->tester->getDisplay();
        $this->assertMatchesRegularExpression('/Module ID\s+\|\s+-/', $display);
        $this->assertMatchesRegularExpression('/Installed\s+\|\s+no/', $display);
        $this->assertMatchesRegularExpression('/Enabled\s+\|\s+no/', $display);
        $this->assertMatchesRegularExpression('/Version \(installed\)\s+\|\s+-/', $display);
    }

    public function testStatusOutputsJsonWhenTheJsonOptionIsPassed(): void
    {
        $this->expectQueryFor('ps_facetedsearch', new ModuleInfos(42, 'ps_facetedsearch', '3.16.1', '3.16.0', false, true));

        $exitCode = $this->tester->execute(['action' => 'status', 'module name' => 'ps_facetedsearch', '--json' => true]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertSame(
            [
                'technical_name' => 'ps_facetedsearch',
                'module_id' => 42,
                'installed' => true,
                'enabled' => false,
                'version' => '3.16.1',
                'installed_version' => '3.16.0',
            ],
            json_decode(trim($this->tester->getDisplay()), true)
        );
    }

    public function testStatusFailsWhenTheModuleIsNotFoundOnDisk(): void
    {
        $this->queryBus
            ->expects($this->once())
            ->method('handle')
            ->willThrowException(new ModuleNotFoundException());

        $exitCode = $this->tester->execute(['action' => 'status', 'module name' => 'unknown_module']);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Module unknown_module was not found on disk.', $this->tester->getDisplay());
    }

    public function testItRejectsAnUnknownAction(): void
    {
        $this->queryBus->expects($this->never())->method('handle');

        $exitCode = $this->tester->execute(['action' => 'explode', 'module name' => 'ps_facetedsearch']);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Unknown module action', $this->tester->getDisplay());
    }

    public function testInstallsFromLocalZipAndDisablesOtherModuleSources(): void
    {
        $zipPath = $this->createModuleZip('mymodule');

        $this->hookManager
            ->method('getHookedModuleIds')
            ->willReturnMap([
                ['actionBeforeInstallModule', [12]],
                ['actionBeforeUpgradeModule', [12, 34]],
            ]);
        $disabledModuleIds = [];
        $this->hookManager
            ->method('disableHooksForModule')
            ->willReturnCallback(function (int $moduleId) use (&$disabledModuleIds): void {
                $disabledModuleIds[] = $moduleId;
            });
        $this->moduleManager
            ->expects($this->once())
            ->method('install')
            ->with('mymodule', $zipPath)
            ->willReturnCallback(function () use (&$disabledModuleIds): bool {
                $this->assertSame([12, 12, 34], $disabledModuleIds);

                return true;
            });

        $exitCode = $this->tester->execute(['action' => 'install', 'module name' => 'mymodule', '--from-zip' => $zipPath]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileExists($zipPath);
    }

    public function testUpgradesAFrozenModuleFromZipWithoutUnfreezingIt(): void
    {
        $zipPath = $this->createModuleZip('mymodule');
        (new FrozenModuleRegistry($this->workDir))->freeze(['mymodule']);
        $this->hookManager->method('getHookedModuleIds')->willReturn([]);

        $registry = new FrozenModuleRegistry($this->workDir);
        $this->tester = $this->createTester(null, $registry);
        $this->moduleManager
            ->expects($this->once())
            ->method('upgrade')
            ->with('mymodule', $zipPath)
            ->willReturnCallback(function () use ($registry): bool {
                $this->assertFalse($registry->isFrozen('mymodule'));

                return true;
            });

        $exitCode = $this->tester->execute(['action' => 'upgrade', 'module name' => 'mymodule', '--from-zip' => $zipPath]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('The module mymodule is frozen: its files are replaced by the given archive', $this->tester->getDisplay());
        $this->assertTrue((new FrozenModuleRegistry($this->workDir))->isFrozen('mymodule'));
    }

    public function testAFrozenModuleStaysFrozenWithoutZip(): void
    {
        $registry = new FrozenModuleRegistry($this->workDir);
        $registry->freeze(['mymodule']);
        $this->tester = $this->createTester(null, $registry);
        $this->moduleManager
            ->expects($this->once())
            ->method('upgrade')
            ->with('mymodule')
            ->willReturnCallback(function () use ($registry): bool {
                $this->assertTrue($registry->isFrozen('mymodule'));

                return true;
            });

        $this->tester->execute(['action' => 'upgrade', 'module name' => 'mymodule']);
    }

    public function testUpgradesFromRemoteZipAndRemovesTheDownload(): void
    {
        $zipContent = file_get_contents($this->createModuleZip('mymodule'));
        $tester = $this->createTester(new MockHttpClient(new MockResponse($zipContent, ['http_code' => 200])));

        $downloadedPath = null;
        $this->moduleManager
            ->expects($this->once())
            ->method('upgrade')
            ->with('mymodule', $this->isType('string'))
            ->willReturnCallback(function (string $name, string $source) use (&$downloadedPath, $zipContent): bool {
                $downloadedPath = $source;
                $this->assertSame($zipContent, file_get_contents($source));

                return true;
            });

        $exitCode = $tester->execute(['action' => 'upgrade', 'module name' => 'mymodule', '--from-zip' => 'https://example.com/mymodule.zip']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertFileDoesNotExist($downloadedPath);
    }

    public function testFailsWhenTheDownloadFails(): void
    {
        $tester = $this->createTester(new MockHttpClient(new MockResponse('', ['http_code' => 404])));
        $this->moduleManager->expects($this->never())->method('upgrade');

        $exitCode = $tester->execute(['action' => 'upgrade', 'module name' => 'mymodule', '--from-zip' => 'https://example.com/mymodule.zip']);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Cannot download the zip archive', $tester->getDisplay());
    }

    public function testFailsWhenTheZipContainsAnotherModule(): void
    {
        $zipPath = $this->createModuleZip('othermodule');
        $this->moduleManager->expects($this->never())->method('install');
        $this->hookManager->expects($this->never())->method('disableHooksForModule');

        $exitCode = $this->tester->execute(['action' => 'install', 'module name' => 'mymodule', '--from-zip' => $zipPath]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('contains the module othermodule', $this->tester->getDisplay());
    }

    public function testFailsWhenTheFileIsNotAZip(): void
    {
        $filePath = $this->workDir . '/mymodule.zip';
        file_put_contents($filePath, 'not a zip');
        $this->moduleManager->expects($this->never())->method('install');

        $exitCode = $this->tester->execute(['action' => 'install', 'module name' => 'mymodule', '--from-zip' => $filePath]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('does not seem to be a valid module zip', $this->tester->getDisplay());
    }

    public function testRejectsAStreamWrapperPath(): void
    {
        $this->moduleManager->expects($this->never())->method('install');

        $exitCode = $this->tester->execute(['action' => 'install', 'module name' => 'mymodule', '--from-zip' => 'phar://' . $this->createModuleZip('mymodule')]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Cannot read the zip archive', $this->tester->getDisplay());
    }

    public function testRejectsTheZipOptionForAnotherAction(): void
    {
        $this->moduleManager->expects($this->never())->method('enable');

        $exitCode = $this->tester->execute(['action' => 'enable', 'module name' => 'mymodule', '--from-zip' => $this->createModuleZip('mymodule')]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('can only be used with these actions', $this->tester->getDisplay());
    }

    public function testInstallsWithoutSourceWhenNoZipIsGiven(): void
    {
        $this->moduleManager
            ->expects($this->once())
            ->method('install')
            ->with('mymodule')
            ->willReturn(true);
        $this->hookManager->expects($this->never())->method('disableHooksForModule');

        $exitCode = $this->tester->execute(['action' => 'install', 'module name' => 'mymodule']);

        $this->assertSame(Command::SUCCESS, $exitCode);
    }

    private function expectQueryFor(string $technicalName, ModuleInfos $moduleInfos): void
    {
        $this->queryBus
            ->expects($this->once())
            ->method('handle')
            ->with($this->callback(
                static fn (GetModuleInfos $query) => $query->getTechnicalName()->getValue() === $technicalName
            ))
            ->willReturn($moduleInfos);
    }

    private function createModuleZip(string $moduleName): string
    {
        $zipPath = $this->workDir . '/' . $moduleName . '.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString($moduleName . '/' . $moduleName . '.php', '<?php');
        $zip->close();

        return $zipPath;
    }

    private function createTester(?HttpClientInterface $httpClient = null, ?FrozenModuleRegistry $frozenModuleRegistry = null): CommandTester
    {
        $legacyContext = $this->createMock(LegacyContext::class);
        $context = $this->createMock(Context::class);
        // Set an employee so the command does not try to build a legacy one.
        $context->employee = $this->createMock(Employee::class);
        $legacyContext->method('getContext')->willReturn($context);

        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->with('PS_LANG_DEFAULT')->willReturn(1);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id, array $parameters = []) => strtr($id, $parameters)
        );

        $command = new ModuleCommand(
            $translator,
            $legacyContext,
            $this->createMock(ModuleSelfConfigurator::class),
            $this->moduleManager,
            $this->createMock(ContextBuilderPreparer::class),
            $configuration,
            $this->queryBus,
            new ZipSourceHandler($this->workDir . '/modules', $translator),
            $httpClient ?? new MockHttpClient(),
            $this->hookManager,
            $frozenModuleRegistry ?? new FrozenModuleRegistry($this->workDir),
        );
        // The command relies on the "formatter" helper provided by the default helper set.
        $command->setApplication(new Application());

        return new CommandTester($command);
    }
}

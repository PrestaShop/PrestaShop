<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Module;

use Exception;
use Module as LegacyModule;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataProvider;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\FrozenModuleException;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\SourceHandlerFactory;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\SourceHandlerInterface;
use PrestaShopBundle\Event\ModuleManagementEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Contracts\Translation\TranslatorInterface;

class ModuleManagerTest extends TestCase
{
    public const INSTALLED_MODULE_NAME = 'installed';
    public const UNINSTALLED_MODULE_NAME = 'uninstalled';
    public const INSTALLED_THEN_UNINSTALLED_MODULE_NAME = 'installed_uninstalled';
    public const FROZEN_MODULE_NAME = 'frozen';
    public const FROZEN_MODULE_NOT_ON_DISK_NAME = 'frozen_not_on_disk';
    private const ARCHIVE = '/tmp/module.zip';

    /** @var ModuleManager */
    private $moduleManager;

    /** @var Module&MockObject */
    private $module;

    /** @var LegacyModule&MockObject */
    private $legacyModule;

    /** @var ModuleRepository&MockObject */
    private $moduleRepository;

    /** @var EventDispatcherInterface&MockObject */
    private $eventDispatcher;

    /** @var SourceHandlerFactory&MockObject */
    private $sourceHandlerFactory;

    /** @var HookManager&MockObject */
    private $hookManager;

    /** @var bool */
    private $onUninstallResult = true;

    private string $projectDir;

    public function setUp(): void
    {
        $translatorMock = $this->createMock(TranslatorInterface::class);
        $translatorMock->method('trans')->willReturnArgument(0);

        $adminModuleDataProvider = $this->createMock(AdminModuleDataProvider::class);
        $adminModuleDataProvider->method('isAllowedAccess')->willReturn(true);

        $this->module = $this->getModuleMock();

        $this->moduleRepository = $this->createMock(ModuleRepository::class);
        $this->moduleRepository->method('getModule')->willReturn($this->module);

        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $this->sourceHandlerFactory = $this->createMock(SourceHandlerFactory::class);
        $this->hookManager = $this->createMock(HookManager::class);

        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('module_manager_test_', true);
        (new Filesystem())->dumpFile(
            $this->projectDir . '/' . FrozenModuleRegistry::FILE_PATH,
            json_encode(['modules' => [self::FROZEN_MODULE_NAME, self::FROZEN_MODULE_NOT_ON_DISK_NAME]])
        );

        $this->moduleManager = $this->getMockBuilder(ModuleManager::class)
            ->setConstructorArgs([
                $this->moduleRepository,
                $this->getModuleDataProviderMock(),
                $adminModuleDataProvider,
                $this->sourceHandlerFactory,
                $translatorMock,
                $this->eventDispatcher,
                $this->hookManager,
                _PS_MODULE_DIR_,
                new XliffFileLoader(),
                null,
                new FrozenModuleRegistry($this->projectDir),
            ])
            ->onlyMethods(['upgradeMigration'])
            ->getMock()
        ;
        $this->moduleManager->method('upgradeMigration')->willReturn(true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testInstall(): void
    {
        $this->assertTrue($this->moduleManager->install(self::INSTALLED_MODULE_NAME));
        $this->assertTrue($this->moduleManager->install(self::UNINSTALLED_MODULE_NAME));
    }

    public function testUninstall(): void
    {
        $this->assertTrue($this->moduleManager->uninstall(self::INSTALLED_MODULE_NAME));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The module %module% must be installed first');
        $this->moduleManager->uninstall(self::UNINSTALLED_MODULE_NAME);
    }

    public function testUninstallFailureStopsPostUninstallActions(): void
    {
        $this->onUninstallResult = false;

        $this->moduleRepository
            ->expects($this->never())
            ->method('getModulePath')
        ;
        $this->eventDispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with(
                $this->isInstanceOf(ModuleManagementEvent::class),
                ModuleManagementEvent::PRE_ACTION
            )
        ;

        $this->assertFalse($this->moduleManager->uninstall(self::INSTALLED_MODULE_NAME, true));
    }

    public function testEnable(): void
    {
        $this->assertTrue($this->moduleManager->enable(self::INSTALLED_MODULE_NAME));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The module %module% must be installed first');
        $this->moduleManager->enable(self::UNINSTALLED_MODULE_NAME);
    }

    public function testDisable(): void
    {
        $this->assertTrue($this->moduleManager->disable(self::INSTALLED_MODULE_NAME));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The module %module% must be installed first');
        $this->moduleManager->disable(self::UNINSTALLED_MODULE_NAME);
    }

    public function testUpgrade(): void
    {
        $this->module->method('get')->with('version')->willReturn('1.0.0');
        $this->assertTrue($this->moduleManager->upgrade(self::INSTALLED_MODULE_NAME));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The module %module% must be installed first');
        $this->moduleManager->upgrade(self::UNINSTALLED_MODULE_NAME);
    }

    public function testUpgradeOfFrozenModuleIsRefusedBeforeTheArchiveIsExtracted(): void
    {
        $this->sourceHandlerFactory->expects($this->never())->method('getHandler');
        $this->hookManager->expects($this->never())->method('exec');

        $this->expectException(FrozenModuleException::class);
        $this->moduleManager->upgrade(self::FROZEN_MODULE_NAME, self::ARCHIVE);
    }

    public function testInstallFromArchiveOfFrozenModuleOnDiskIsRefused(): void
    {
        $this->sourceHandlerFactory->expects($this->never())->method('getHandler');

        $this->expectException(FrozenModuleException::class);
        $this->moduleManager->install(self::FROZEN_MODULE_NAME, self::ARCHIVE);
    }

    public function testInstallFromArchiveOfFrozenModuleNotOnDiskIsAllowed(): void
    {
        $handler = $this->createMock(SourceHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with(self::ARCHIVE);
        $this->sourceHandlerFactory->method('getHandler')->willReturn($handler);

        $this->assertTrue($this->moduleManager->install(self::FROZEN_MODULE_NOT_ON_DISK_NAME, self::ARCHIVE));
    }

    public function testInstallOfFrozenModuleAlreadyOnDiskIsAllowed(): void
    {
        $this->assertTrue($this->moduleManager->install(self::FROZEN_MODULE_NAME));
    }

    public function testUploadOfFrozenModuleIsRefusedBeforeTheArchiveIsExtracted(): void
    {
        $handler = $this->createMock(SourceHandlerInterface::class);
        $handler->method('getModuleName')->willReturn(self::FROZEN_MODULE_NAME);
        $handler->expects($this->never())->method('handle');
        $this->sourceHandlerFactory->method('getHandler')->willReturn($handler);

        $this->expectException(FrozenModuleException::class);
        $this->moduleManager->upload(self::ARCHIVE);
    }

    public function testUploadOfModuleNotFrozen(): void
    {
        $handler = $this->createMock(SourceHandlerInterface::class);
        $handler->method('getModuleName')->willReturn(self::INSTALLED_MODULE_NAME);
        $handler->expects($this->once())->method('handle')->with(self::ARCHIVE);
        $this->sourceHandlerFactory->method('getHandler')->willReturn($handler);

        $this->assertSame(self::INSTALLED_MODULE_NAME, $this->moduleManager->upload(self::ARCHIVE));
    }

    public function testReset(): void
    {
        $this->module->expects($this->once())->method('onReset');
        $this->module->expects($this->once())->method('onInstall');
        $this->module->expects($this->once())->method('onUninstall');
        $this->assertTrue($this->moduleManager->reset(self::INSTALLED_THEN_UNINSTALLED_MODULE_NAME, false));
        $this->assertTrue($this->moduleManager->reset(self::INSTALLED_MODULE_NAME, true));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The module %module% must be installed first');
        $this->moduleManager->reset(self::UNINSTALLED_MODULE_NAME);
    }

    public function testPostInstall(): void
    {
        $this->assertTrue($this->moduleManager->postInstall(self::INSTALLED_MODULE_NAME));
        $this->assertFalse($this->moduleManager->postInstall(self::UNINSTALLED_MODULE_NAME));
    }

    public function testIsEnabled(): void
    {
        $this->assertTrue($this->moduleManager->isEnabled(self::INSTALLED_MODULE_NAME));
        $this->assertFalse($this->moduleManager->isEnabled(self::UNINSTALLED_MODULE_NAME));
    }

    public function testIsInstalled(): void
    {
        $this->assertTrue($this->moduleManager->isInstalled(self::INSTALLED_MODULE_NAME));
        $this->assertFalse($this->moduleManager->isInstalled(self::UNINSTALLED_MODULE_NAME));
    }

    public function testGetError(): void
    {
        $this->legacyModule->method('getErrors')->willReturnOnConsecutiveCalls([], ['my error']);
        $this->module->method('hasValidInstance')->willReturnOnConsecutiveCalls(false, true, true);

        $this->assertEquals(
            'The module %module% is invalid and cannot be loaded.',
            $this->moduleManager->getError(self::INSTALLED_MODULE_NAME)
        );

        $this->assertEquals(
            'Unfortunately, the module %module% did not return additional details.',
            $this->moduleManager->getError(self::INSTALLED_MODULE_NAME)
        );

        $this->assertEquals(
            'my error',
            $this->moduleManager->getError(self::INSTALLED_MODULE_NAME)
        );
    }

    /**
     * @return Module&MockObject
     */
    private function getModuleMock(): Module
    {
        /** @var Module&MockObject $module */
        $module = $this->getMockBuilder(Module::class)
            ->disableOriginalConstructor()
            ->enableOriginalClone()
            ->getMock()
        ;

        $this->legacyModule = $this->getMockBuilder(LegacyModule::class)
            ->disableOriginalConstructor()
            ->enableOriginalClone()
            ->addMethods(['reset'])
            ->onlyMethods(['getErrors'])
            ->getMock()
        ;
        $this->legacyModule->method('reset')->willReturn(true);

        $module->method('get')->with('version')->willReturn('1.0.0');
        $module->method('onInstall')->willReturn(true);
        $module->method('onUninstall')->willReturnCallback(function (): bool {
            return $this->onUninstallResult;
        });
        $module->method('onEnable')->willReturn(true);
        $module->method('onDisable')->willReturn(true);
        $module->method('onUpgrade')->willReturn(true);
        $module->method('onReset')->willReturn(true);
        $module->method('onPostInstall')->willReturn(true);
        $module->method('getInstance')->willReturn($this->legacyModule);

        return $module;
    }

    private function getModuleDataProviderMock(): ModuleDataProvider
    {
        $moduleDataProvider = $this->createMock(ModuleDataProvider::class);

        // When you reset a module, there is 2 ways: using the reset function or using uninstall then install.
        // With the second way, we need to be sure that the module is installed before calling uninstall and uninstalled
        // before calling install. This callback returns true twice and then false to simulate the expected behavior
        // for the `INSTALLED_THEN_UNINSTALLED_MODULE_NAME` module name
        $isInstalledCallback = new class() {
            private $count = 0;

            public function isInstalled($name)
            {
                return $name === ModuleManagerTest::INSTALLED_MODULE_NAME
                    || ($name === ModuleManagerTest::INSTALLED_THEN_UNINSTALLED_MODULE_NAME
                        && ++$this->count < 3);
            }
        };

        $moduleDataProvider->method('isInstalled')
            ->willReturnCallback([$isInstalledCallback, 'isInstalled'])
        ;

        $moduleDataProvider->method('isEnabled')
            ->willReturnMap([
                [self::INSTALLED_MODULE_NAME, true],
                [self::UNINSTALLED_MODULE_NAME, false],
            ])
        ;

        $moduleDataProvider->method('getModuleIdByName')
            ->willReturnMap([
                [self::INSTALLED_MODULE_NAME, false, 1],
                [self::UNINSTALLED_MODULE_NAME, false, null],
            ])
        ;

        $moduleDataProvider->method('isOnDisk')->willReturnCallback(
            static fn (string $name): bool => $name !== self::FROZEN_MODULE_NOT_ON_DISK_NAME
        );

        return $moduleDataProvider;
    }
}

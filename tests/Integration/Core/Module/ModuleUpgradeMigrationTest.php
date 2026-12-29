<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Module;

use Db;
use DbPDO;
use Module as LegacyModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataUpdater;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\SourceHandlerFactory;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Tests\Integration\Utility\ContextMocker;
use Tools;

final class ModuleUpgradeMigrationTest extends TestCase
{
    private const MODULE = 'psupgradeversiontest';

    #[DataProvider('migrationOutcomes')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUpgradePersistsOnlySuccessfullyAppliedVersions(string $path, string $scenario, bool $expectedResult, string $expectedVersion): void
    {
        $filesystem = new Filesystem();
        $directory = _PS_MODULE_DIR_ . self::MODULE;
        self::assertDirectoryDoesNotExist($directory);
        $context = (new ContextMocker())->mockContext();
        $db = Db::getInstance();
        $fileExistenceCache = new ReflectionProperty(Tools::class, 'file_exists_cache');
        $originalCache = $fileExistenceCache->getValue();
        $inserted = false;
        try {
            // The updater scans every module and may rewrite its config.xml. Limit discovery to this fixture.
            $cache = $originalCache;
            foreach (LegacyModule::getModulesDirOnDisk() as $name) {
                $cache[_PS_MODULE_DIR_ . $name . '/' . $name . '.php'] = false;
            }
            $fileExistenceCache->setValue(null, $cache);
            $this->createModule($filesystem, $directory, $scenario);
            $inserted = $db->insert('module', ['name' => self::MODULE, 'active' => 0, 'version' => '1.0.0']);
            self::assertTrue($inserted);

            $module = LegacyModule::getInstanceByName(self::MODULE);
            self::assertInstanceOf(LegacyModule::class, $module);
            if ($scenario === 'final write failure') {
                $failingDb = new class(_DB_SERVER_, _DB_USER_, _DB_PASSWD_, _DB_NAME_) extends DbPDO {
                    public int $failedVersionWrites = 0;

                    public function execute($sql, $use_cache = true)
                    {
                        if (is_string($sql) && str_contains($sql, "SET m.`version` = '1.2.0'") && str_contains($sql, "WHERE m.`name` = 'psupgradeversiontest'")) {
                            ++$this->failedVersionWrites;

                            return false;
                        }

                        return parent::execute($sql, $use_cache);
                    }
                };
                Db::setInstanceForTesting($failingDb);
            }

            $result = $path === 'manager'
                ? $this->createManager()->upgrade(self::MODULE)
                : (new ModuleDataUpdater())->upgrade(self::MODULE);

            self::assertSame($expectedResult, $result);
            self::assertSame($expectedVersion, $db->getValue('SELECT `version` FROM `' . _DB_PREFIX_ . 'module` WHERE `name` = "' . self::MODULE . '"', false));
            if ($scenario === 'script failure without errors') {
                self::assertSame([], $module->getErrors());
            }
            if (isset($failingDb)) {
                self::assertSame(1, $failingDb->failedVersionWrites);
            }
        } finally {
            Db::setInstanceForTesting($db);
            $fileExistenceCache->setValue(null, $originalCache);
            if ($inserted) {
                $db->delete('module', '`name` = "' . self::MODULE . '"');
            }
            $filesystem->remove($directory);
            $context->resetContext();
        }
    }

    public static function migrationOutcomes(): iterable
    {
        foreach (['manager', 'updater'] as $path) {
            yield "$path succeeds" => [$path, 'success', true, '1.2.0'];
            yield "$path script returns false without errors" => [$path, 'script failure without errors', false, '1.0.0'];
            yield "$path partially succeeds" => [$path, 'partial failure', false, '1.1.0'];
            yield "$path final write fails" => [$path, 'final write failure', false, '1.1.0'];
        }
    }

    private function createModule(Filesystem $filesystem, string $directory, string $scenario): void
    {
        $reportErrors = $scenario !== 'script failure without errors' ? 'true' : 'false';
        $moduleClass = sprintf(<<<'PHP'
            <?php
            class PsUpgradeVersionTest extends Module
            {
                public function __construct()
                {
                    $this->name = 'psupgradeversiontest';
                    $this->version = '1.2.0';
                    $this->displayName = 'Upgrade version fixture';
                    parent::__construct();
                }

                protected function setUpgradeMessage($upgrade_detail)
                {
                    if (%s) {
                        parent::setUpgradeMessage($upgrade_detail);
                    }
                }
            }
            PHP, $reportErrors);
        $filesystem->dumpFile($directory . '/' . self::MODULE . '.php', $moduleClass);
        $firstResult = $scenario === 'script failure without errors' ? 'false' : 'true';
        $filesystem->dumpFile($directory . '/upgrade/upgrade-1.1.0.php', '<?php function upgrade_module_1_1_0($module) { return ' . $firstResult . '; }');
        if ($scenario === 'partial failure') {
            $filesystem->dumpFile($directory . '/upgrade/upgrade-1.1.1.php', '<?php function upgrade_module_1_1_1($module) { return false; }');
        }
    }

    private function createManager(): ModuleManager
    {
        $translator = new IdentityTranslator();
        $repository = $this->createMock(ModuleRepository::class);
        $repository->method('getModule')->with(self::MODULE)->willReturn(new Module(['name' => self::MODULE, 'version' => '1.2.0']));
        $adminDataProvider = $this->createMock(AdminModuleDataProvider::class);
        $adminDataProvider->method('isAllowedAccess')->willReturn(true);

        return new ModuleManager(
            $repository,
            new ModuleDataProvider(new NullLogger(), $translator),
            $adminDataProvider,
            $this->createMock(SourceHandlerFactory::class),
            $translator,
            new EventDispatcher(),
            $this->createMock(HookManager::class),
            _PS_MODULE_DIR_,
            new XliffFileLoader(),
        );
    }
}

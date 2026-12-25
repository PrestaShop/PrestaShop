<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Classes\module;

use Cache;
use Context;
use Db;
use FrontController;
use Module;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Addon\Module\ModuleManagerBuilder;
use ReflectionMethod;
use Shop;
use Tests\Integration\Utility\ContextMockerTrait;

/**
 * These tests install and uninstalls modules causing the cache to be cleared. So it's better to run it isolated.
 *
 * @group isolatedProcess
 */
class ModuleTest extends TestCase
{
    use ContextMockerTrait;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::mockContext();
    }

    /**
     * @return array a list of modules to control override features
     */
    public static function providerModulesOnDisk(): array
    {
        return [
            ['bankwire'],
            ['ganalytics'],
            ['ps_emailsubscription'],
            ['ps_featuredproducts'],
        ];
    }

    /**
     * Check if html in trans is not escaped by trans method but escaped with htmlspecialchars on parameters
     *
     * @dataProvider providerModulesOnDisk
     *
     * @param string $moduleName the module name
     */
    public function testTrans(string $moduleName): void
    {
        $module = Module::getInstanceByName($moduleName);
        $transMethod = new ReflectionMethod($module, 'trans');
        $trans = $transMethod->invoke($module, '<a href="test">%d Succesful deletion "%s"</a>', [10, '<b>stringTest</b>'], 'Admin.Notifications.Success');
        $this->assertEquals('<a href="test">10 Succesful deletion "<b>stringTest</b>"</a>', $trans);

        $trans = $transMethod->invoke($module, '<a href="test">%d Succesful deletion "%s"</a>', [10, htmlspecialchars('<b>stringTest</b>')], 'Admin.Notifications.Success');
        $this->assertEquals('<a href="test">10 Succesful deletion "&lt;b&gt;stringTest&lt;/b&gt;"</a>', $trans);
    }

    /**
     * @dataProvider providerModulesOnDisk
     * Note: improves module list fixtures in order to cancel any override.
     *
     * @param string $moduleName the module name
     */
    public function testDummyGetOverride(string $moduleName): void
    {
        $module = Module::getInstanceByName($moduleName);

        $this->assertNotFalse($module);
        $this->assertInstanceOf(Module::class, $module);
        $this->assertEmpty($module->getOverrides());
    }

    public function testRealOverrideInModuleDir(): void
    {
        HelperModule::addModule('pscsx3241');
        $module = Module::getInstanceByName('pscsx3241');
        $overrides = $module->getOverrides();

        $this->assertContains('Cart', $overrides);
        $this->assertContains('DummyAdminController', $overrides);
        $this->assertCount(2, $overrides);

        HelperModule::removeModule('pscsx3241');
    }

    /**
     * Test if a module return the good possible hooks list.
     * This test is done on the bankwire generic module.
     *
     * Note: improves module list fixtures in order to get an explicit list of hooks.
     */
    public function testGetRightListForModule(): void
    {
        ModuleManagerBuilder::getInstance()->build()->install('bankwire');
        $module = Module::getInstanceByName('bankwire');
        Cache::clean('hook_alias');
        $possibleHooksList = $module->getPossibleHooksList();

        $this->assertCount(3, $possibleHooksList);

        $this->assertEquals('displayHome', $possibleHooksList[0]['name']);
        $this->assertEquals('displayPaymentReturn', $possibleHooksList[1]['name']);
        $this->assertEquals('paymentOptions', $possibleHooksList[2]['name']);

        Module::getInstanceByName('bankwire')->uninstall();
    }

    public function testLookupsFollowModuleLifecycle(): void
    {
        if (Module::isInstalled('bankwire')) {
            Module::getInstanceByName('bankwire')->uninstall();
        }

        $this->assertGreaterThan(0, Module::getModuleIdByName('ps_featuredproducts'));
        $this->assertSame(0, Module::getModuleIdByName('bankwire'));
        $this->assertFalse(Module::isInstalled('bankwire'));
        $this->assertFalse(Module::isEnabled('bankwire'));
        $this->assertSame(0, Module::getModuleIdByName('not_a_module'));

        $this->assertTrue(ModuleManagerBuilder::getInstance()->build()->install('bankwire'));
        $module = Module::getInstanceByName('bankwire');
        $this->assertSame((int) $module->id, Module::getModuleIdByName('bankwire'));
        $this->assertSame((int) $module->id, Module::getModuleIdByName('BankWire'));
        $this->assertTrue(Module::isInstalled('bankwire'));
        $this->assertTrue(Module::isEnabled('bankwire'));

        $this->assertTrue($module->disable());
        $this->assertTrue(Module::isInstalled('bankwire'));
        $this->assertFalse(Module::isEnabled('bankwire'));

        $this->assertTrue($module->enable());
        $this->assertTrue(Module::isEnabled('bankwire'));

        // Another process removes the shop association, the lookups are only reset by clearing the cache
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'module_shop` WHERE `id_module` = ' . (int) $module->id);
        Cache::clear();
        $this->assertTrue(Module::isInstalled('bankwire'));
        $this->assertFalse(Module::isEnabled('bankwire'));

        $this->assertTrue($module->enable());
        $this->assertTrue(Module::isEnabled('bankwire'));

        $this->assertTrue($module->uninstall());
        $this->assertSame(0, Module::getModuleIdByName('bankwire'));
        $this->assertFalse(Module::isInstalled('bankwire'));
        $this->assertFalse(Module::isEnabled('bankwire'));
    }

    public function testIsEnabledFollowsContextShop(): void
    {
        if (Module::isInstalled('bankwire')) {
            Module::getInstanceByName('bankwire')->uninstall();
        }
        $this->assertTrue(ModuleManagerBuilder::getInstance()->build()->install('bankwire'));
        $module = Module::getInstanceByName('bankwire');
        $context = Context::getContext();
        $contextShop = $context->shop;

        try {
            // Enabled in shop 1 only
            Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'module_shop` WHERE `id_module` = ' . (int) $module->id . ' AND `id_shop` <> 1');
            Cache::clear();
            $this->assertSame(1, (int) $contextShop->id);
            $this->assertTrue(Module::isEnabled('bankwire'));

            $otherShop = new Shop();
            $otherShop->id = 2;
            $context->shop = $otherShop;
            $this->assertFalse(Module::isEnabled('bankwire'));
            $this->assertTrue(Module::isInstalled('bankwire'));
        } finally {
            $context->shop = $contextShop;
            $module->uninstall();
        }
    }

    /**
     * @dataProvider providerControllers
     */
    public function testConstructorsRunTheModuleListQueryOnce(?string $controllerClass): void
    {
        $context = Context::getContext();
        $previousController = $context->controller;
        $context->controller = $controllerClass === null ? null : $this->createMock($controllerClass);

        try {
            Module::resetStaticCache();
            $moduleIds = array_column(Db::getInstance()->executeS('SELECT `id_module`, `name` FROM `' . _DB_PREFIX_ . 'module` ORDER BY `id_module` LIMIT 20'), 'id_module', 'name');
            $this->assertGreaterThan(1, count($moduleIds));

            $selectsBefore = $this->countSelectQueries();
            foreach ($moduleIds as $name => $moduleId) {
                $this->assertSame((int) $moduleId, (int) $this->constructModule($name)->id);
            }
            $name = array_key_first($moduleIds);
            $this->assertTrue(Module::isInstalled($name));
            $this->assertSame((int) $moduleIds[$name], Module::getModuleIdByName($name));
            Module::isEnabled($name);

            $this->assertSame(1, $this->countSelectQueries() - $selectsBefore);
        } finally {
            $context->controller = $previousController;
        }
    }

    public function providerControllers(): array
    {
        return [
            'front controller' => [FrontController::class],
            'no legacy controller' => [null],
        ];
    }

    public function testConstructorReadsModuleIdAndStatusPerShop(): void
    {
        if (Module::isInstalled('bankwire')) {
            Module::getInstanceByName('bankwire')->uninstall();
        }
        $this->assertSame(0, (int) $this->constructModule('bankwire')->id);
        $this->assertFalse((bool) $this->constructModule('bankwire')->active);

        $this->assertTrue(ModuleManagerBuilder::getInstance()->build()->install('bankwire'));
        $module = Module::getInstanceByName('bankwire');
        $moduleId = (int) Db::getInstance()->getValue('SELECT `id_module` FROM `' . _DB_PREFIX_ . 'module` WHERE `name` = "bankwire"');
        $context = Context::getContext();
        $contextShop = $context->shop;

        try {
            $this->assertGreaterThan(0, $moduleId);
            $this->assertSame($moduleId, (int) $this->constructModule('bankwire')->id);
            $this->assertTrue((bool) $this->constructModule('bankwire')->active);

            $this->assertTrue($module->disable());
            $this->assertSame($moduleId, (int) $this->constructModule('bankwire')->id);
            $this->assertFalse((bool) $this->constructModule('bankwire')->active);

            $this->assertTrue($module->enable());
            $this->assertTrue((bool) $this->constructModule('bankwire')->active);

            // Enabled in shop 1 only
            Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'module_shop` WHERE `id_module` = ' . $moduleId . ' AND `id_shop` <> 1');
            Cache::clear();
            $this->assertSame(1, (int) $contextShop->id);
            $this->assertTrue((bool) $this->constructModule('bankwire')->active);

            $otherShop = new Shop();
            $otherShop->id = 2;
            $context->shop = $otherShop;
            $otherShopModule = $this->constructModule('bankwire');
            $this->assertSame($moduleId, (int) $otherShopModule->id);
            $this->assertFalse((bool) $otherShopModule->active);
        } finally {
            $context->shop = $contextShop;
            $module->uninstall();
        }

        $uninstalled = $this->constructModule('bankwire');
        $this->assertSame(0, (int) $uninstalled->id);
        $this->assertFalse((bool) $uninstalled->active);
    }

    private function constructModule(string $name): Module
    {
        return new class($name) extends Module {
            public function __construct(string $moduleName)
            {
                $this->name = $moduleName;
                parent::__construct();
            }
        };
    }

    private function countSelectQueries(): int
    {
        $status = Db::getInstance()->executeS("SHOW SESSION STATUS LIKE 'Com_select'", true, false);

        return (int) $status[0]['Value'];
    }
}

define('_RESSOURCE_MODULE_DIR_', realpath(dirname(__FILE__, 4) . '/Resources/modules_tests/'));

class HelperModule
{
    /**
     * Copy the directory in resources which get the name $module_dir_name in the module directory
     *
     * @param string $module_dir_name take the directory name of a module contain in /home/prestashop/tests/resources/module
     */
    public static function addModule(string $module_dir_name): bool
    {
        if (is_dir(_RESSOURCE_MODULE_DIR_ . '/' . $module_dir_name)) {
            self::recurseCopy(_RESSOURCE_MODULE_DIR_ . '/' . $module_dir_name, _PS_MODULE_DIR_ . '/' . $module_dir_name);

            return true;
        }

        return false;
    }

    /**
     * Delete the directory in /home/prestashop/module which get the name $module_dir_name
     *
     * @param string $module_dir_name take the directory name of a module contain in /home/prestashop/module
     */
    public static function removeModule(string $module_dir_name): bool
    {
        if (is_dir(_PS_MODULE_DIR_ . '/' . $module_dir_name)) {
            self::recurseDelete(_PS_MODULE_DIR_ . '/' . $module_dir_name);

            return true;
        }

        return false;
    }

    /**
     * Recursivly copy a directory
     *
     * @param string $src the source path (eg. /home/dir/to/copy)
     * @param string $dst the destination path (eg. /home/)
     */
    private static function recurseCopy(string $src, string $dst): void
    {
        $dirp = opendir($src);
        @mkdir($dst);
        $file = readdir($dirp);
        while ($file !== false) {
            if ($file != '.' && $file != '..') {
                if (is_dir($src . '/' . $file)) {
                    self::recurseCopy($src . '/' . $file, $dst . '/' . $file);
                } else {
                    copy($src . '/' . $file, $dst . '/' . $file);
                }
            }
            $file = readdir($dirp);
        }
        closedir($dirp);
    }

    /**
     * Recursivly delete a directory
     *
     * @param string $dir the directory to delete path (eg. /home/dir/to/delete)
     */
    private static function recurseDelete(string $dir): void
    {
        $dirp = opendir($dir);
        $file = readdir($dirp);
        while ($file !== false) {
            if ($file != '.' && $file != '..') {
                if (is_dir($dir . '/' . $file)) {
                    self::recurseDelete($dir . '/' . $file);
                } else {
                    unlink($dir . '/' . $file);
                }
            }
            $file = readdir($dirp);
        }
        closedir($dirp);
        rmdir($dir);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Classes;

use Access;
use Db;
use Employee;
use Language;
use Module;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Security\Permission;
use Tab;
use Tests\Resources\DatabaseDump;

class AccessTest extends TestCase
{
    private const TRANSLATOR_PROFILE_ID = 3;

    /** @var Tab|null */
    private $classNameTab;

    /** @var Tab|null */
    private $classNameTabChild;

    /** @var Tab|null */
    private $routeNameTab;

    /** @var Tab|null */
    private $routeNameTabChild;

    protected function setUp(): void
    {
        parent::setUp();

        // Remove tabs
        $result = Db::getInstance((bool) _PS_USE_SQL_SLAVE_)->executeS(
            'SELECT id_tab, class_name, route_name FROM `' . _DB_PREFIX_ . 'tab` WHERE `module` = "module_test_tab"',
            true,
            false
        );
        foreach ($result as $row) {
            $tab = new Tab($row['id_tab']);
            $tab->delete();
        }

        $this->classNameTab = $this->routeNameTab = $this->classNameTabChild = $this->routeNameTabChild = null;
    }

    public function testFindSlugByIdTab(): void
    {
        $this->createTestTabs();

        $this->assertEquals('ROLE_MOD_TAB_ADMINCLASSNAMETEST_', Access::findSlugByIdTab($this->classNameTab->id));
        $this->assertEquals('ROLE_MOD_TAB_ADMINCLASSNAMETEST_', Access::findSlugByIdTab($this->routeNameTab->id));
    }

    public function testFindSlugByIdParentTab(): void
    {
        $this->createTestTabs();
        $this->createTestTabsChildren();

        $classSlugs = Access::findSlugByIdParentTab($this->classNameTab->id);
        $this->assertNotEmpty($classSlugs);
        $this->assertEquals('AdminClassNameTestChild', $classSlugs[0]['class_name']);

        $routeSlugs = Access::findSlugByIdParentTab($this->routeNameTab->id);
        $this->assertNotEmpty($routeSlugs);
        $this->assertEquals('AdminClassNameTestChild', $routeSlugs[0]['class_name']);
    }

    #[DataProvider('provideLegacyAuthorizations')]
    public function testLegacyAndCrudAuthorizationsAreEquivalent(string $legacyName, string $action, string $expected): void
    {
        $this->assertSame($expected, Access::getAuthorizationFromLegacy($legacyName));
        $this->assertSame($expected, Access::getAuthorizationFromLegacy($action));
    }

    public static function provideLegacyAuthorizations(): iterable
    {
        yield ['add', Permission::CREATE, 'CREATE'];
        yield ['view', Permission::READ, 'READ'];
        yield ['edit', Permission::UPDATE, 'UPDATE'];
        yield ['configure', Permission::UPDATE, 'UPDATE'];
        yield ['delete', Permission::DELETE, 'DELETE'];
        yield ['uninstall', Permission::DELETE, 'DELETE'];
    }

    #[DataProvider('provideModulePermissions')]
    public function testModulePermissionAcceptsLegacyAndCrudNames(string $legacyName, string $action): void
    {
        $moduleId = (int) Module::getModuleIdByName('ps_banner');
        $this->assertGreaterThan(0, $moduleId);
        $employee = new Employee();
        $employee->id_profile = self::TRANSLATOR_PROFILE_ID;
        $roleId = (int) Db::getInstance()->getValue(sprintf(
            "SELECT id_authorization_role FROM %sauthorization_role WHERE slug = '%s'",
            _DB_PREFIX_,
            Permission::getModuleRole('ps_banner', $action)
        ));

        try {
            foreach ([true, false] as $granted) {
                Db::getInstance()->delete('module_access', 'id_profile = ' . self::TRANSLATOR_PROFILE_ID . ' AND id_authorization_role = ' . $roleId);
                if ($granted) {
                    Db::getInstance()->insert('module_access', ['id_profile' => self::TRANSLATOR_PROFILE_ID, 'id_authorization_role' => $roleId]);
                }
                $this->assertSame($granted, (bool) Module::getPermissionStatic($moduleId, $legacyName, $employee));
                $this->assertSame($granted, (bool) Module::getPermissionStatic($moduleId, $action, $employee));
            }
            $this->assertFalse(Module::getPermissionStatic($moduleId, Permission::CREATE, $employee));
        } finally {
            DatabaseDump::restoreTables(['module_access']);
        }
    }

    public static function provideModulePermissions(): iterable
    {
        yield ['view', Permission::READ];
        yield ['configure', Permission::UPDATE];
        yield ['uninstall', Permission::DELETE];
    }

    #[DataProvider('providerSluggifyTab')]
    public function testSluggifyTab(string $expected, array $tab, string $authorization): void
    {
        $this->assertEquals(
            $expected,
            Access::sluggifyTab($tab, $authorization)
        );
    }

    public static function providerSluggifyTab(): iterable
    {
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_',
            ['class_name' => 'AdminClassNameTest'],
            '',
        ];
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_READ',
            ['class_name' => 'AdminClassNameTest'],
            'READ',
        ];
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_',
            ['class_name' => 'AdminClassNameTest', 'route_name' => null],
            '',
        ];
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_read',
            ['class_name' => 'AdminClassNameTest', 'route_name' => null],
            'read',
        ];
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_',
            ['class_name' => 'AdminClassNameTest', 'route_name' => 'admin_route_name_test'],
            '',
        ];
        yield [
            'ROLE_MOD_TAB_ADMINCLASSNAMETEST_READ',
            ['class_name' => 'AdminClassNameTest', 'route_name' => 'admin_route_name_test'],
            'READ',
        ];
    }

    public function testFindIdTabByAuthSlug(): void
    {
        $this->createTestTabs();

        $this->assertEquals($this->classNameTab->id, Access::findIdTabByAuthSlug('ROLE_MOD_TAB_ADMINCLASSNAMETEST_READ'));
    }

    private function createTestTabs(): void
    {
        $this->classNameTab = new Tab();
        $this->classNameTab->active = true;
        $this->classNameTab->class_name = 'AdminClassNameTest';
        $this->classNameTab->name = [];
        foreach (Language::getLanguages(true) as $lang) {
            $this->classNameTab->name[$lang['id_lang']] = 'Class name tab';
        }
        $this->classNameTab->id_parent = (int) Tab::getIdFromClassName('AdminParentThemes');
        $this->classNameTab->module = 'module_test_tab';

        $this->routeNameTab = clone $this->classNameTab;
        $this->routeNameTab->route_name = 'admin_route_name_test';
        $this->routeNameTab->name = [];
        foreach (Language::getLanguages(true) as $lang) {
            $this->routeNameTab->name[$lang['id_lang']] = 'Route name tab';
        }

        // Add in DB
        $this->classNameTab->add(true, true);
        $this->routeNameTab->add(true, true);
    }

    private function createTestTabsChildren(): void
    {
        $this->classNameTabChild = new Tab();
        $this->classNameTabChild->active = true;
        $this->classNameTabChild->class_name = 'AdminClassNameTestChild';
        $this->classNameTabChild->name = [];
        foreach (Language::getLanguages(true) as $lang) {
            $this->classNameTabChild->name[$lang['id_lang']] = 'Class name tab child';
        }
        $this->classNameTabChild->id_parent = $this->classNameTab->id;
        $this->classNameTabChild->module = 'module_test_tab';

        $this->routeNameTabChild = clone $this->classNameTabChild;
        $this->routeNameTabChild->route_name = 'admin_route_name_test_child';
        $this->routeNameTabChild->name = [];
        foreach (Language::getLanguages(true) as $lang) {
            $this->routeNameTabChild->name[$lang['id_lang']] = 'Route name tab child';
        }
        $this->routeNameTabChild->id_parent = $this->routeNameTab->id;

        // Add in DB
        $this->classNameTabChild->add(true, true);
        $this->routeNameTabChild->add(true, true);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Db;
use Module;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateModulePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateTabPermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetPermissionsForConfiguration;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ConfigurablePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\ControllerPermission;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\ModulePermission;
use Tab;

class PermissionFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * This is ugly but the employee used has few impact for now anyway, and super admin should have ID 1 in the fixtures
     */
    private const SUPER_ADMIN_ID = 1;

    /**
     * @Then /^the permissions configuration for profile (.+) should (allow|not allow) editing permissions$/
     */
    public function assertEmployeeEditPermission(string $profileReference, string $expected): void
    {
        $profileId = (int) $this->getSharedStorage()->get($profileReference);
        /** @var ConfigurablePermissions $configuration */
        $configuration = $this->getQueryBus()->handle(new GetPermissionsForConfiguration($profileId));

        Assert::assertSame('allow' === $expected, $configuration->hasEmployeeEditPermission());
    }

    /**
     * @Then profile :profileReference should have the following permissions for tabs:
     *
     * @param string $profileReference
     * @param TableNode $table
     */
    public function assertTabsPermissionForProfile(string $profileReference, TableNode $table): void
    {
        $configuration = $this->getConfigurablePermissions();
        $tabsPermissionsForAllProfiles = $configuration->getProfilePermissionsForTabs();
        $profileId = $this->getSharedStorage()->get($profileReference);

        Assert::assertNotEmpty($tabsPermissionsForAllProfiles[$profileId]);
        $profileTabsPermissions = $tabsPermissionsForAllProfiles[$profileId];

        $expectedTabsPermissions = $table->getRowsHash();
        foreach ($expectedTabsPermissions as $tabName => $serializedTabPermissions) {
            $tabId = Tab::getIdFromClassName($tabName);
            Assert::assertNotFalse($tabId, sprintf('No tab found for %s', $tabName));

            $tabPermissions = $this->getPermissionsFromTabArray($profileTabsPermissions[$tabId]);
            $expectedTabPermissions = $this->unserializeTabPermissions($serializedTabPermissions);
            Assert::assertEquals(
                $expectedTabPermissions,
                $tabPermissions,
                sprintf(
                    'Incorrect permissions for profile %s for tab %s expected %s but got %s instead',
                    $profileReference,
                    $tabName,
                    var_export($expectedTabPermissions, true),
                    var_export($tabPermissions, true)
                )
            );
        }
    }

    /**
     * @When /^I (disable|enable) (view|add|edit|delete|all) permission for tab (.*) for profile (.*)/
     *
     * @param string $action
     * @param string $permission
     * @param string $profileReference
     */
    public function updateTabPermission(string $action, string $permission, string $tabName, string $profileReference): void
    {
        $this->getCommandBus()->handle(new UpdateTabPermissionsCommand(
            $this->getSharedStorage()->get($profileReference),
            Tab::getIdFromClassName($tabName),
            $permission,
            $action === 'enable'
        ));
    }

    /**
     * @Then profile :profileReference should have the following permissions for modules:
     *
     * @param string $profileReference
     * @param TableNode $table
     */
    public function assertModulesPermissionForProfile(string $profileReference, TableNode $table): void
    {
        $configuration = $this->getConfigurablePermissions();
        $modulesPermissionsForAllProfiles = $configuration->getProfilePermissionsForModules();
        $profileId = $this->getSharedStorage()->get($profileReference);

        Assert::assertNotEmpty($modulesPermissionsForAllProfiles[$profileId]);
        $profileModulesPermissions = $modulesPermissionsForAllProfiles[$profileId];

        $expectedModulesPermissions = $table->getRowsHash();
        foreach ($expectedModulesPermissions as $moduleName => $serializedModulePermissions) {
            $modulePermissions = $this->getPermissionsFromModuleArray($profileModulesPermissions[strtoupper($moduleName)]);
            $expectedModulePermissions = $this->unserializeModulePermissions($serializedModulePermissions);
            Assert::assertEquals(
                $expectedModulePermissions,
                $modulePermissions,
                sprintf(
                    'Incorrect permissions for profile %s for module %s expected %s but got %s instead',
                    $profileReference,
                    $moduleName,
                    var_export($expectedModulePermissions, true),
                    var_export($modulePermissions, true)
                )
            );
        }
    }

    /**
     * @When /^I (disable|enable) (view|configure|uninstall) permission for module (.*) for profile (.*)/
     *
     * @param string $action
     * @param string $permission
     * @param string $profileReference
     */
    public function updateModulePermission(string $action, string $permission, string $moduleName, string $profileReference): void
    {
        $this->getCommandBus()->handle(new UpdateModulePermissionsCommand(
            $this->getSharedStorage()->get($profileReference),
            Module::getModuleIdByName($moduleName),
            $permission,
            $action === 'enable'
        ));
    }

    /**
     * @When I try to enable view permission for tab :tabName for unknown profile :profileId
     */
    public function updateTabPermissionOfUnknownProfile(string $tabName, int $profileId): void
    {
        $this->tryCommand(new UpdateTabPermissionsCommand($profileId, Tab::getIdFromClassName($tabName), ControllerPermission::VIEW, true));
    }

    /**
     * @When I try to enable view permission for module :moduleName for unknown profile :profileId
     */
    public function updateModulePermissionOfUnknownProfile(string $moduleName, int $profileId): void
    {
        $this->tryCommand(new UpdateModulePermissionsCommand($profileId, Module::getModuleIdByName($moduleName), ModulePermission::VIEW, true));
    }

    /**
     * @When I try to enable view permission for unknown module :moduleId for profile :profileReference
     */
    public function updatePermissionOfUnknownModule(int $moduleId, string $profileReference): void
    {
        $this->tryCommand(new UpdateModulePermissionsCommand($this->getSharedStorage()->get($profileReference), $moduleId, ModulePermission::VIEW, true));
    }

    /**
     * @When I try to get the permissions configuration for unknown profile :profileId
     */
    public function getPermissionsConfigurationOfUnknownProfile(int $profileId): void
    {
        try {
            $this->getQueryBus()->handle(new GetPermissionsForConfiguration($profileId));
        } catch (ProfileNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When /^I (disable|enable) (view|configure|uninstall) permission for all modules for profile (.*)$/
     */
    public function updateAllModulesPermission(string $action, string $permission, string $profileReference): void
    {
        $this->getCommandBus()->handle(new UpdateModulePermissionsCommand(
            $this->getSharedStorage()->get($profileReference),
            -1,
            $permission,
            $action === 'enable'
        ));
    }

    /**
     * @Then I should get an error that the profile of the permissions was not found
     */
    public function assertLastErrorIsProfileNotFound(): void
    {
        $this->assertLastErrorIs(ProfileNotFoundException::class);
    }

    /**
     * @Then I should get an error that the module of the permissions was not found
     */
    public function assertLastErrorIsModuleNotFound(): void
    {
        $this->assertLastErrorIs(ModuleNotFoundException::class);
    }

    /**
     * @Then no permission should be stored for unknown profile :profileId
     */
    public function assertNoStoredPermission(int $profileId): void
    {
        foreach (['access', 'module_access'] as $table) {
            Assert::assertSame(0, (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '` WHERE `id_profile` = ' . $profileId
            ));
        }
    }

    private function tryCommand(object $command): void
    {
        try {
            $this->getCommandBus()->handle($command);
        } catch (ProfileNotFoundException|ModuleNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @param array $tab
     *
     * @return array<string, bool>
     */
    private function getPermissionsFromModuleArray(array $tab): array
    {
        return [
            ModulePermission::VIEW => (bool) $tab[ModulePermission::VIEW],
            ModulePermission::CONFIGURE => (bool) $tab[ModulePermission::CONFIGURE],
            ModulePermission::UNINSTALL => (bool) $tab[ModulePermission::UNINSTALL],
        ];
    }

    /**
     * @param array $tab
     *
     * @return array<string, bool>
     */
    private function getPermissionsFromTabArray(array $tab): array
    {
        return [
            ControllerPermission::VIEW => (bool) $tab[ControllerPermission::VIEW],
            ControllerPermission::ADD => (bool) $tab[ControllerPermission::ADD],
            ControllerPermission::EDIT => (bool) $tab[ControllerPermission::EDIT],
            ControllerPermission::DELETE => (bool) $tab[ControllerPermission::DELETE],
        ];
    }

    /**
     * Transforms serialized string into array of permissions
     *
     *    "view,add" => [view => true, add => true, edit => false, delete => false]
     *    "edit,delete" => [view => false, add => false, edit => true, delete => true]
     *
     * @param string $serializedTabPermissions
     *
     * @return array<string, bool>
     */
    private function unserializeTabPermissions(string $serializedTabPermissions): array
    {
        $permissions = explode(',', $serializedTabPermissions);

        return [
            ControllerPermission::VIEW => in_array(ControllerPermission::VIEW, $permissions),
            ControllerPermission::ADD => in_array(ControllerPermission::ADD, $permissions),
            ControllerPermission::EDIT => in_array(ControllerPermission::EDIT, $permissions),
            ControllerPermission::DELETE => in_array(ControllerPermission::DELETE, $permissions),
        ];
    }

    /**
     * Transforms serialized string into array of permissions
     *
     *    "view,configure" => [view => true, configure => true, uninstall => false]
     *    "view,uninstall" => [view => true, configure => false, uninstall => true]
     *
     * @param string $serializedTabPermissions
     *
     * @return array<string, bool>
     */
    private function unserializeModulePermissions(string $serializedTabPermissions): array
    {
        $permissions = explode(',', $serializedTabPermissions);

        return [
            ModulePermission::VIEW => in_array(ModulePermission::VIEW, $permissions),
            ModulePermission::CONFIGURE => in_array(ModulePermission::CONFIGURE, $permissions),
            ModulePermission::UNINSTALL => in_array(ModulePermission::UNINSTALL, $permissions),
        ];
    }

    /**
     * Return big fat configuration object with all the data, the input employee has few impact since the object contains
     * everything anyway.
     *
     * @return ConfigurablePermissions
     */
    private function getConfigurablePermissions(): ConfigurablePermissions
    {
        return $this->getQueryBus()->handle(new GetPermissionsForConfiguration(self::SUPER_ADMIN_ID));
    }
}

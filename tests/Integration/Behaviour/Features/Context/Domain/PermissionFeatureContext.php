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
use PrestaShop\PrestaShop\Core\Domain\Exception\DomainException;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\CannotUpdateSuperAdminPermissionsException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\PermissionUpdateNotAllowedException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Tab\Exception\TabNotFoundException;
use PrestaShop\PrestaShop\Core\Security\Permission;
use Tab;

class PermissionFeatureContext extends AbstractDomainFeatureContext
{
    private const NON_EXISTING_ID = 987654;
    private const SUPPORTED_PERMISSIONS = [
        'tab' => [Permission::CREATE, Permission::READ, Permission::UPDATE, Permission::DELETE],
        'module' => [Permission::READ, Permission::UPDATE, Permission::DELETE],
    ];

    /**
     * @Given profile :profileReference does not exist
     */
    public function setNonExistingProfile(string $profileReference): void
    {
        $this->getSharedStorage()->set($profileReference, self::NON_EXISTING_ID);
    }

    /**
     * @When I update the permissions of profile :profileReference with:
     *
     * Each row is a "tab" or a "module" and holds all its granted permissions.
     */
    public function updatePermissions(string $profileReference, TableNode $table): void
    {
        $tabPermissions = $modulePermissions = [];
        foreach ($table->getColumnsHash() as $row) {
            if ('tab' === $row['type']) {
                $tabPermissions[] = ['tabId' => (int) Tab::getIdFromClassName($row['name']) ?: self::NON_EXISTING_ID]
                    + $this->unserializePermissions($row['permissions'], self::SUPPORTED_PERMISSIONS['tab']);
            } else {
                $modulePermissions[] = ['moduleId' => (int) Module::getModuleIdByName($row['name']) ?: self::NON_EXISTING_ID]
                    + $this->unserializePermissions($row['permissions'], self::SUPPORTED_PERMISSIONS['module']);
            }
        }

        try {
            $command = new UpdateProfilePermissionsCommand($this->getSharedStorage()->get($profileReference));
            if (!empty($tabPermissions)) {
                $command->setTabPermissions($tabPermissions);
            }
            if (!empty($modulePermissions)) {
                $command->setModulePermissions($modulePermissions);
            }
            $this->getCommandBus()->handle($command);
        } catch (DomainException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I request the permissions of profile :profileReference
     */
    public function requestPermissions(string $profileReference): void
    {
        try {
            $this->getProfilePermissions($profileReference);
        } catch (DomainException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then profile :profileReference should have the following permissions:
     *
     * Same format as the update.
     */
    public function assertPermissions(string $profileReference, TableNode $table): void
    {
        $profilePermissions = $this->getProfilePermissions($profileReference);
        $permissions = ['tab' => [], 'module' => []];
        foreach ($profilePermissions->getTabPermissions() as $tab) {
            Assert::assertSame((int) Tab::getIdFromClassName($tab->getClassName()), $tab->getTabId());
            $permissions['tab'][$tab->getClassName()] = [
                Permission::CREATE => $tab->getCreate(),
                Permission::READ => $tab->getRead(),
                Permission::UPDATE => $tab->getUpdate(),
                Permission::DELETE => $tab->getDelete(),
            ];
        }
        foreach ($profilePermissions->getModulePermissions() as $module) {
            Assert::assertSame((int) Module::getModuleIdByName($module->getTechnicalName()), $module->getModuleId());
            $permissions['module'][$module->getTechnicalName()] = [
                Permission::READ => $module->getRead(),
                Permission::UPDATE => $module->getUpdate(),
                Permission::DELETE => $module->getDelete(),
            ];
        }

        foreach ($table->getColumnsHash() as $row) {
            Assert::assertArrayHasKey($row['name'], $permissions[$row['type']]);
            Assert::assertSame(
                $this->unserializePermissions($row['permissions'], self::SUPPORTED_PERMISSIONS[$row['type']]),
                $permissions[$row['type']][$row['name']],
                sprintf('Unexpected permissions on %s for profile %s', $row['name'], $profileReference)
            );
        }
    }

    /**
     * @Then /^the permissions of profile "(.+)" should (be|not be) the super admin ones$/
     */
    public function assertIsSuperAdmin(string $profileReference, string $expected): void
    {
        Assert::assertSame('be' === $expected, $this->getProfilePermissions($profileReference)->isSuperAdmin());
    }

    /**
     * @Then the permissions of profile :profileReference should not contain tab :className
     */
    public function assertTabIsNotConfigurable(string $profileReference, string $className): void
    {
        foreach ($this->getProfilePermissions($profileReference)->getTabPermissions() as $tab) {
            Assert::assertNotSame($className, $tab->getClassName());
        }
    }

    /**
     * Roles that the page does not show can only be read and written in database.
     *
     * @Given profile :profileReference has the hidden role :slug
     */
    public function grantHiddenRole(string $profileReference, string $slug): void
    {
        $table = str_contains($slug, '_MODULE_') ? 'module_access' : 'access';
        Db::getInstance()->execute(sprintf(
            'INSERT IGNORE INTO %1$s%2$s (id_profile, id_authorization_role) SELECT %3$d, id_authorization_role FROM %1$sauthorization_role WHERE slug = "%4$s"',
            _DB_PREFIX_,
            $table,
            $this->getSharedStorage()->get($profileReference),
            pSQL($slug)
        ));
        $this->assertHiddenRole($profileReference, $slug);
    }

    /**
     * @Then profile :profileReference should still have the hidden role :slug
     */
    public function assertHiddenRole(string $profileReference, string $slug): void
    {
        $table = str_contains($slug, '_MODULE_') ? 'module_access' : 'access';
        Assert::assertSame(1, (int) Db::getInstance()->getValue(sprintf(
            'SELECT COUNT(*) FROM %1$s%2$s a INNER JOIN %1$sauthorization_role r USING (id_authorization_role) WHERE a.id_profile = %3$d AND r.slug = "%4$s"',
            _DB_PREFIX_,
            $table,
            $this->getSharedStorage()->get($profileReference),
            pSQL($slug)
        )));
    }

    /**
     * @Then I should get an error that the permissions of the super admin cannot be updated
     */
    public function assertLastErrorIsSuperAdmin(): void
    {
        $this->assertLastErrorIs(CannotUpdateSuperAdminPermissionsException::class);
    }

    /**
     * @Then I should get an error that the profile was not found
     */
    public function assertLastErrorIsProfileNotFound(): void
    {
        $this->assertLastErrorIs(ProfileNotFoundException::class);
    }

    /**
     * @Then I should get an error that the tab was not found
     */
    public function assertLastErrorIsTabNotFound(): void
    {
        $this->assertLastErrorIs(TabNotFoundException::class);
    }

    /**
     * @Then I should get an error that the module was not found
     */
    public function assertLastErrorIsModuleNotFound(): void
    {
        $this->assertLastErrorIs(ModuleNotFoundException::class);
    }

    /**
     * @Then /^I should get an error that a (tab|module) is provided more than once$/
     */
    public function assertLastErrorIsDuplicate(string $type): void
    {
        $this->assertLastErrorIs(
            ProfileConstraintException::class,
            'tab' === $type ? ProfileConstraintException::DUPLICATED_TAB_PERMISSION : ProfileConstraintException::DUPLICATED_MODULE_PERMISSION
        );
    }

    /**
     * @Then I should get an error that I cannot update permissions
     */
    public function assertLastErrorIsMissingUpdateRight(): void
    {
        $this->assertLastErrorIs(PermissionUpdateNotAllowedException::class, PermissionUpdateNotAllowedException::MISSING_UPDATE_RIGHT);
    }

    /**
     * @Then I should get an error that I do not have the permissions I change
     */
    public function assertLastErrorIsPermissionNotOwned(): void
    {
        $this->assertLastErrorIs(PermissionUpdateNotAllowedException::class, PermissionUpdateNotAllowedException::PERMISSION_NOT_OWNED);
    }

    private function getProfilePermissions(string $profileReference): ProfilePermissions
    {
        $profileId = $this->getSharedStorage()->get($profileReference);
        /** @var ProfilePermissions $profilePermissions */
        $profilePermissions = $this->getQueryBus()->handle(new GetProfilePermissions($profileId));
        Assert::assertSame($profileId, $profilePermissions->getProfileId());

        return $profilePermissions;
    }

    /**
     * "create,read" => [create => true, read => true, update => false, delete => false]
     *
     * @param string[] $supportedPermissions
     *
     * @return array<string, bool>
     */
    private function unserializePermissions(string $serializedPermissions, array $supportedPermissions): array
    {
        $granted = array_filter(explode(',', $serializedPermissions));
        Assert::assertEmpty(array_diff($granted, $supportedPermissions), sprintf('Unknown permission in "%s"', $serializedPermissions));

        $permissions = [];
        foreach ($supportedPermissions as $permission) {
            $permissions[$permission] = in_array($permission, $granted, true);
        }

        return $permissions;
    }
}

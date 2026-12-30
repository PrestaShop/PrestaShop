<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Profile\Permission\ConfigurableTabsProvider;
use PrestaShop\PrestaShop\Adapter\Profile\Permission\Repository\ProfilePermissionRepository;
use PrestaShop\PrestaShop\Adapter\Profile\Repository\ProfileRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\CommandHandler\UpdateProfilePermissionsHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\CannotUpdateSuperAdminPermissionsException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\PermissionUpdateNotAllowedException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\ModulePermissionUpdate;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\TabPermissionUpdate;
use PrestaShop\PrestaShop\Core\Domain\Tab\Exception\TabNotFoundException;
use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Entity\Repository\ModuleRepository;
use Profile;

#[AsCommandHandler]
final class UpdateProfilePermissionsHandler implements UpdateProfilePermissionsHandlerInterface
{
    public function __construct(
        private readonly ProfileRepository $profileRepository,
        private readonly ProfilePermissionRepository $permissionRepository,
        private readonly ModuleRepository $moduleRepository,
        private readonly ConfigurableTabsProvider $configurableTabsProvider,
        private readonly EmployeeContext $employeeContext,
    ) {
    }

    public function handle(UpdateProfilePermissionsCommand $command): void
    {
        $profileId = $command->getProfileId()->getValue();
        $this->profileRepository->assertProfileExists($command->getProfileId());

        if ($profileId === EmployeeContext::SUPER_ADMIN_PROFILE_ID) {
            throw new CannotUpdateSuperAdminPermissionsException('The permissions of the super admin profile cannot be updated');
        }

        $grantedRoles = array_flip($this->permissionRepository->getGrantedRoles($profileId));
        $isChanged = static fn (bool $isGranted, string $role): bool => $isGranted !== isset($grantedRoles[$role]);
        $tabRoles = array_filter($this->getTabRoles($command->getTabPermissions() ?? []), $isChanged, ARRAY_FILTER_USE_BOTH);
        $moduleRoles = array_filter($this->getModuleRoles($command->getModulePermissions() ?? []), $isChanged, ARRAY_FILTER_USE_BOTH);

        $this->assertEmployeeCanUpdate(array_keys($tabRoles + $moduleRoles));

        $this->permissionRepository->updateRoles($profileId, $tabRoles, $moduleRoles);
        Profile::resetStaticCache();
    }

    /**
     * @param TabPermissionUpdate[] $updates
     *
     * @return array<string, bool>
     */
    private function getTabRoles(array $updates): array
    {
        $tabs = $this->configurableTabsProvider->getTabs();
        $roles = [];
        foreach ($updates as $update) {
            $tabId = $update->getTabId()->getValue();
            if (!isset($tabs[$tabId])) {
                throw new TabNotFoundException(sprintf('Tab with id "%d" was not found, or its permissions cannot be configured', $tabId));
            }
            foreach ($update->getPermissions() as $permission => $isGranted) {
                $roles[Permission::getTabRole($tabs[$tabId]->getClassName(), $permission)] = $isGranted;
            }
        }

        return $roles;
    }

    /**
     * @param ModulePermissionUpdate[] $updates
     *
     * @return array<string, bool>
     */
    private function getModuleRoles(array $updates): array
    {
        $modules = $this->moduleRepository->getInstalledModuleNames();
        $roles = [];
        foreach ($updates as $update) {
            $moduleId = $update->getModuleId()->getValue();
            if (!isset($modules[$moduleId])) {
                throw new ModuleNotFoundException(sprintf('Module with id "%d" was not found', $moduleId));
            }
            foreach ($update->getPermissions() as $permission => $isGranted) {
                $roles[Permission::getModuleRole($modules[$moduleId], $permission)] = $isGranted;
            }
        }

        return $roles;
    }

    /**
     * Without an employee (Admin API, command line) the access is controlled by the caller, e.g. the API scopes.
     *
     * @param string[] $changedRoles
     */
    private function assertEmployeeCanUpdate(array $changedRoles): void
    {
        $employee = $this->employeeContext->getEmployee();
        if (null === $employee || $this->employeeContext->isSuperAdmin()) {
            return;
        }

        $employeeRoles = $this->permissionRepository->getGrantedRoles($employee->getProfileId());
        if (!in_array(Permission::getTabRole('AdminAccess', Permission::UPDATE), $employeeRoles, true)) {
            throw new PermissionUpdateNotAllowedException('The employee cannot update permissions', PermissionUpdateNotAllowedException::MISSING_UPDATE_RIGHT);
        }

        $notOwnedRoles = array_diff($changedRoles, $employeeRoles);
        if (!empty($notOwnedRoles)) {
            throw new PermissionUpdateNotAllowedException(
                sprintf('The employee cannot change permissions that they do not have: %s', implode(', ', $notOwnedRoles)),
                PermissionUpdateNotAllowedException::PERMISSION_NOT_OWNED
            );
        }
    }
}

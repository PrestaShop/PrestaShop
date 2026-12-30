<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Permission\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Profile\Permission\ConfigurableTabsProvider;
use PrestaShop\PrestaShop\Adapter\Profile\Permission\Repository\ProfilePermissionRepository;
use PrestaShop\PrestaShop\Adapter\Profile\Repository\ProfileRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryHandler\GetProfilePermissionsHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfileModulePermission;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfileTabPermission;
use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Entity\Repository\ModuleRepository;

#[AsQueryHandler]
final class GetProfilePermissionsHandler implements GetProfilePermissionsHandlerInterface
{
    public function __construct(
        private readonly ProfileRepository $profileRepository,
        private readonly ProfilePermissionRepository $permissionRepository,
        private readonly ModuleRepository $moduleRepository,
        private readonly ConfigurableTabsProvider $configurableTabsProvider,
    ) {
    }

    public function handle(GetProfilePermissions $query): ProfilePermissions
    {
        $profileId = $query->getProfileId()->getValue();
        $this->profileRepository->assertProfileExists($query->getProfileId());

        $isSuperAdmin = $profileId === EmployeeContext::SUPER_ADMIN_PROFILE_ID;
        $grantedRoles = array_flip($this->permissionRepository->getGrantedRoles($profileId));
        $isGranted = static fn (string $role): bool => $isSuperAdmin || isset($grantedRoles[$role]);

        $tabPermissions = [];
        foreach ($this->configurableTabsProvider->getTabs() as $tabId => $tab) {
            $tabPermissions[] = new ProfileTabPermission(
                $tabId,
                $tab->getClassName(),
                $isGranted(Permission::getTabRole($tab->getClassName(), Permission::CREATE)),
                $isGranted(Permission::getTabRole($tab->getClassName(), Permission::READ)),
                $isGranted(Permission::getTabRole($tab->getClassName(), Permission::UPDATE)),
                $isGranted(Permission::getTabRole($tab->getClassName(), Permission::DELETE)),
            );
        }

        $modulePermissions = [];
        foreach ($this->moduleRepository->getInstalledModuleNames() as $moduleId => $technicalName) {
            $modulePermissions[] = new ProfileModulePermission(
                $moduleId,
                $technicalName,
                $isGranted(Permission::getModuleRole($technicalName, Permission::READ)),
                $isGranted(Permission::getModuleRole($technicalName, Permission::UPDATE)),
                $isGranted(Permission::getModuleRole($technicalName, Permission::DELETE)),
            );
        }

        return new ProfilePermissions($profileId, $isSuperAdmin, $tabPermissions, $modulePermissions);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\OptionProvider;

use PrestaShop\PrestaShop\Adapter\Profile\Permission\PermissionLabelsProvider;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfilePermissions;
use PrestaShop\PrestaShop\Core\Security\Permission;

/**
 * Provides the rows of the two permission tables. A permission is editable when the employee has it.
 */
final class ProfilePermissionsFormOptionsProvider implements FormOptionsProviderInterface
{
    public function __construct(
        private readonly CommandBusInterface $queryBus,
        private readonly EmployeeContext $employeeContext,
        private readonly PermissionLabelsProvider $labelsProvider,
    ) {
    }

    public function getOptions(int $id, array $data): array
    {
        /** @var ProfilePermissions $profilePermissions */
        $profilePermissions = $this->queryBus->handle(new GetProfilePermissions($id));

        $employee = $this->employeeContext->getEmployee();
        /** @var ProfilePermissions|null $employeePermissions */
        $employeePermissions = $employee ? $this->queryBus->handle(new GetProfilePermissions($employee->getProfileId())) : null;

        return [
            'tab_rows' => $this->getTabRows($profilePermissions, $employeePermissions),
            'module_rows' => $this->getModuleRows($profilePermissions, $employeePermissions),
        ];
    }

    public function getDefaultOptions(array $data): array
    {
        return [];
    }

    private function getTabRows(ProfilePermissions $profilePermissions, ?ProfilePermissions $employeePermissions): array
    {
        $granted = $this->indexTabPermissions($profilePermissions);
        $owned = $employeePermissions ? $this->indexTabPermissions($employeePermissions) : [];

        $rows = [];
        foreach ($this->labelsProvider->getTabs() as $tab) {
            if (isset($granted[$tab['id']])) {
                $rows[] = $tab + [
                    'permissions' => $granted[$tab['id']],
                    'editable' => $owned[$tab['id']] ?? array_map(static fn (): bool => false, $granted[$tab['id']]),
                ];
            }
        }

        return $rows;
    }

    private function getModuleRows(ProfilePermissions $profilePermissions, ?ProfilePermissions $employeePermissions): array
    {
        $granted = $this->indexModulePermissions($profilePermissions);
        $owned = $employeePermissions ? $this->indexModulePermissions($employeePermissions) : [];

        $rows = [];
        foreach ($this->labelsProvider->getModules() as $moduleId => $label) {
            if (isset($granted[$moduleId])) {
                $rows[] = [
                    'id' => $moduleId,
                    'parentId' => null,
                    'level' => 0,
                    'label' => $label,
                    'permissions' => $granted[$moduleId],
                    'editable' => $owned[$moduleId] ?? array_map(static fn (): bool => false, $granted[$moduleId]),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, bool>>
     */
    private function indexTabPermissions(ProfilePermissions $permissions): array
    {
        $indexed = [];
        foreach ($permissions->getTabPermissions() as $tab) {
            $indexed[$tab->getTabId()] = [
                Permission::CREATE => $tab->getCreate(),
                Permission::READ => $tab->getRead(),
                Permission::UPDATE => $tab->getUpdate(),
                Permission::DELETE => $tab->getDelete(),
            ];
        }

        return $indexed;
    }

    /**
     * @return array<int, array<string, bool>>
     */
    private function indexModulePermissions(ProfilePermissions $permissions): array
    {
        $indexed = [];
        foreach ($permissions->getModulePermissions() as $module) {
            $indexed[$module->getModuleId()] = [
                Permission::READ => $module->getRead(),
                Permission::UPDATE => $module->getUpdate(),
                Permission::DELETE => $module->getDelete(),
            ];
        }

        return $indexed;
    }
}

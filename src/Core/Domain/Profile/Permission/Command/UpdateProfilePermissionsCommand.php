<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command;

use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\ModulePermissionUpdate;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\TabPermissionUpdate;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;

/**
 * Updates the permissions of one profile. A list, a tab or a module that is not provided is left unchanged.
 */
final class UpdateProfilePermissionsCommand
{
    private readonly ProfileId $profileId;

    /**
     * @var TabPermissionUpdate[]|null
     */
    private ?array $tabPermissions = null;

    /**
     * @var ModulePermissionUpdate[]|null
     */
    private ?array $modulePermissions = null;

    /**
     * @throws ProfileConstraintException
     */
    public function __construct(int $profileId)
    {
        $this->profileId = new ProfileId($profileId);
    }

    public function getProfileId(): ProfileId
    {
        return $this->profileId;
    }

    /**
     * @return TabPermissionUpdate[]|null
     */
    public function getTabPermissions(): ?array
    {
        return $this->tabPermissions;
    }

    /**
     * @param array<array{tabId: int, create: bool, read: bool, update: bool, delete: bool}> $tabPermissions
     *
     * @throws ProfileConstraintException
     */
    public function setTabPermissions(array $tabPermissions): self
    {
        $updates = [];
        foreach ($tabPermissions as $row) {
            $update = TabPermissionUpdate::fromArray($row);
            $tabId = $update->getTabId()->getValue();
            if (isset($updates[$tabId])) {
                throw new ProfileConstraintException(sprintf('Tab "%d" is provided more than once', $tabId), ProfileConstraintException::DUPLICATED_TAB_PERMISSION);
            }
            $updates[$tabId] = $update;
        }
        $this->tabPermissions = array_values($updates);

        return $this;
    }

    /**
     * @return ModulePermissionUpdate[]|null
     */
    public function getModulePermissions(): ?array
    {
        return $this->modulePermissions;
    }

    /**
     * @param array<array{moduleId: int, read: bool, update: bool, delete: bool}> $modulePermissions
     *
     * @throws ProfileConstraintException
     */
    public function setModulePermissions(array $modulePermissions): self
    {
        $updates = [];
        foreach ($modulePermissions as $row) {
            $update = ModulePermissionUpdate::fromArray($row);
            $moduleId = $update->getModuleId()->getValue();
            if (isset($updates[$moduleId])) {
                throw new ProfileConstraintException(sprintf('Module "%d" is provided more than once', $moduleId), ProfileConstraintException::DUPLICATED_MODULE_PERMISSION);
            }
            $updates[$moduleId] = $update;
        }
        $this->modulePermissions = array_values($updates);

        return $this;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Security\Permission;

/**
 * New state of all the permissions of a profile on one module
 */
final class ModulePermissionUpdate
{
    public const PERMISSIONS = [Permission::READ, Permission::UPDATE, Permission::DELETE];

    /**
     * @param array<string, bool> $permissions
     */
    private function __construct(
        private readonly ModuleId $moduleId,
        private readonly array $permissions,
    ) {
    }

    /**
     * Every permission is required, so that a forgotten one is never silently removed.
     *
     * @throws ProfileConstraintException
     */
    public static function fromArray(mixed $row): self
    {
        if (!is_array($row) || !is_int($row['moduleId'] ?? null) || $row['moduleId'] <= 0) {
            throw new ProfileConstraintException('Each module permission needs a positive integer "moduleId"', ProfileConstraintException::INVALID_MODULE_PERMISSION);
        }

        $permissions = [];
        foreach (self::PERMISSIONS as $permission) {
            if (!is_bool($row[$permission] ?? null)) {
                throw new ProfileConstraintException(sprintf('The permission "%s" of the module "%d" must be a boolean', $permission, $row['moduleId']), ProfileConstraintException::INVALID_MODULE_PERMISSION);
            }
            $permissions[$permission] = $row[$permission];
        }

        return new self(new ModuleId($row['moduleId']), $permissions);
    }

    public function getModuleId(): ModuleId
    {
        return $this->moduleId;
    }

    /**
     * @return array<string, bool>
     */
    public function getPermissions(): array
    {
        return $this->permissions;
    }
}

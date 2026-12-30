<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Tab\ValueObject\TabId;
use PrestaShop\PrestaShop\Core\Security\Permission;

/**
 * New state of all the permissions of a profile on one tab
 */
final class TabPermissionUpdate
{
    public const PERMISSIONS = [Permission::CREATE, Permission::READ, Permission::UPDATE, Permission::DELETE];

    /**
     * @param array<string, bool> $permissions
     */
    private function __construct(
        private readonly TabId $tabId,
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
        if (!is_array($row) || !is_int($row['tabId'] ?? null) || $row['tabId'] <= 0) {
            throw new ProfileConstraintException('Each tab permission needs a positive integer "tabId"', ProfileConstraintException::INVALID_TAB_PERMISSION);
        }

        $permissions = [];
        foreach (self::PERMISSIONS as $permission) {
            if (!is_bool($row[$permission] ?? null)) {
                throw new ProfileConstraintException(sprintf('The permission "%s" of the tab "%d" must be a boolean', $permission, $row['tabId']), ProfileConstraintException::INVALID_TAB_PERMISSION);
            }
            $permissions[$permission] = $row[$permission];
        }

        return new self(new TabId($row['tabId']), $permissions);
    }

    public function getTabId(): TabId
    {
        return $this->tabId;
    }

    /**
     * @return array<string, bool>
     */
    public function getPermissions(): array
    {
        return $this->permissions;
    }
}

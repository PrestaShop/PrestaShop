<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult;

final class ProfilePermissions
{
    /**
     * @param ProfileTabPermission[] $tabPermissions
     * @param ProfileModulePermission[] $modulePermissions
     */
    public function __construct(
        private readonly int $profileId,
        private readonly bool $superAdmin,
        private readonly array $tabPermissions,
        private readonly array $modulePermissions,
    ) {
    }

    public function getProfileId(): int
    {
        return $this->profileId;
    }

    /**
     * The super admin profile always has every permission, they cannot be modified.
     */
    public function isSuperAdmin(): bool
    {
        return $this->superAdmin;
    }

    /**
     * @return ProfileTabPermission[]
     */
    public function getTabPermissions(): array
    {
        return $this->tabPermissions;
    }

    /**
     * @return ProfileModulePermission[]
     */
    public function getModulePermissions(): array
    {
        return $this->modulePermissions;
    }
}

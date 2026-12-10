<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command;

use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Sets the modules authorized for a customer group on the shops of the constraint the group is associated to, the
 * other shops of the group keep their own modules. Like GetCustomerGroupForEditing with the same constraint, the list
 * holds the modules authorized on at least one of these shops: the modules added to it are authorized on each of them,
 * the modules removed from it are removed from each of them, the others stay as they are on each shop.
 */
final class SetCustomerGroupAuthorizedModulesCommand
{
    private GroupId $customerGroupId;

    /**
     * @var ModuleId[]
     */
    private array $moduleIds;

    /**
     * @param int[] $moduleIds
     */
    public function __construct(
        int $customerGroupId,
        array $moduleIds,
        private readonly ShopConstraint $shopConstraint,
    ) {
        $this->customerGroupId = new GroupId($customerGroupId);
        $this->moduleIds = array_map(static fn (int $moduleId): ModuleId => new ModuleId($moduleId), array_values(array_unique($moduleIds)));
    }

    public function getCustomerGroupId(): GroupId
    {
        return $this->customerGroupId;
    }

    /**
     * @return ModuleId[]
     */
    public function getModuleIds(): array
    {
        return $this->moduleIds;
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }
}

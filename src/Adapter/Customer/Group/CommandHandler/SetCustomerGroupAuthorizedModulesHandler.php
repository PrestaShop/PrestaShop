<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\CommandHandler;

use Cache;
use Hook;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\SetCustomerGroupAuthorizedModulesCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CommandHandler\SetCustomerGroupAuthorizedModulesHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;

#[AsCommandHandler]
final class SetCustomerGroupAuthorizedModulesHandler implements SetCustomerGroupAuthorizedModulesHandlerInterface
{
    public function __construct(
        private readonly CustomerGroupValidator $customerGroupValidator,
        private readonly GroupRepository $customerGroupRepository,
        private readonly ShopRepository $shopRepository,
    ) {
    }

    public function handle(SetCustomerGroupAuthorizedModulesCommand $command): void
    {
        $groupId = $command->getCustomerGroupId()->getValue();
        $this->customerGroupRepository->assertGroupExists($command->getCustomerGroupId());
        $this->customerGroupValidator->validateModules($command->getModuleIds());

        $shopIds = array_values(array_intersect(
            $this->customerGroupRepository->getAssociatedShopIds($groupId),
            $this->shopRepository->getAssociatedShopIds($command->getShopConstraint())
        ));
        $moduleIds = array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getModuleIds());
        // Only the modules switched on or off are applied, so the differences between the shops are kept
        $previousModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds($groupId, $shopIds);
        $addedModuleIds = array_diff($moduleIds, $previousModuleIds);
        $removedModuleIds = array_diff($previousModuleIds, $moduleIds);
        if (empty($addedModuleIds) && empty($removedModuleIds)) {
            return;
        }

        foreach ($shopIds as $shopId) {
            $shopModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds($groupId, [$shopId]);
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                array_values(array_diff(array_unique(array_merge($shopModuleIds, $addedModuleIds)), $removedModuleIds)),
                [$shopId]
            );
        }
        // The front office caches the modules executed per hook, filtered on the customer groups
        Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
    }
}

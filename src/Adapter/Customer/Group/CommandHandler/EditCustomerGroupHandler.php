<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\CommandHandler;

use Cache;
use Hook;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\CategoryReductionRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CommandHandler\EditCustomerGroupHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShopBundle\Entity\Repository\ModuleRepository;

#[AsCommandHandler]
class EditCustomerGroupHandler implements EditCustomerGroupHandlerInterface
{
    public function __construct(
        private readonly CustomerGroupValidator $customerGroupValidator,
        private readonly GroupRepository $customerGroupRepository,
        private readonly ModuleRepository $moduleRepository,
        private readonly CategoryReductionRepository $categoryReductionRepository,
        private readonly ShopRepository $shopRepository,
    ) {
    }

    public function handle(EditCustomerGroupCommand $command): void
    {
        $customerGroup = $this->customerGroupRepository->get($command->getCustomerGroupId());

        $propertiesToUpdate = [];
        if (null !== $command->getLocalizedNames()) {
            $customerGroup->name = $command->getLocalizedNames();
            $propertiesToUpdate['name'] = array_keys($command->getLocalizedNames());
        }

        if (null !== $command->getReductionPercent()) {
            $customerGroup->reduction = (string) $command->getReductionPercent();
            $propertiesToUpdate[] = 'reduction';
        }

        if (null !== $command->displayPriceTaxExcluded()) {
            $customerGroup->price_display_method = (int) $command->displayPriceTaxExcluded();
            $propertiesToUpdate[] = 'price_display_method';
        }

        if (null !== $command->showPrice()) {
            $customerGroup->show_prices = $command->showPrice();
            $propertiesToUpdate[] = 'show_prices';
        }

        $previousShopIds = $this->customerGroupRepository->getAssociatedShopIds((int) $customerGroup->id);
        if (null !== $command->getShopIds()) {
            $customerGroup->id_shop_list = array_values(array_unique(array_map(fn (ShopId $shopId) => $shopId->getValue(), $command->getShopIds())));
        } else {
            // We force the id_shop_list with the currently associated values or the associations will be messed with whatever is in the legacy context
            $customerGroup->id_shop_list = $previousShopIds;
        }

        $this->customerGroupValidator->validate($customerGroup);
        if (null !== $command->getCategoryReductions()) {
            $this->customerGroupValidator->validateCategoryReductions($command->getCategoryReductions());
        }
        if (null !== $command->getAuthorizedModuleIds()) {
            $this->customerGroupValidator->validateModules($command->getAuthorizedModuleIds());
        }

        $groupId = $command->getCustomerGroupId()->getValue();
        if (null !== $command->getCategoryReductions()) {
            $this->categoryReductionRepository->setCategoryReductions($groupId, $command->getCategoryReductions());
        }
        $this->customerGroupRepository->partialUpdate($customerGroup, $propertiesToUpdate);

        $modulesChanged = false;
        $constraintShopIds = null === $command->getAuthorizedModulesShopConstraint()
            ? []
            : $this->shopRepository->getAssociatedShopIds($command->getAuthorizedModulesShopConstraint());
        // The switches apply to the shops the group had within the constraint, the ones the modules were read from
        $switchedShopIds = array_values(array_intersect($previousShopIds, $constraintShopIds));
        if (null !== $command->getAuthorizedModuleIds()) {
            $modulesChanged = $this->applySwitchedModules($groupId, $this->getModuleIds($command), $switchedShopIds);
        }

        $addedShopIds = array_values(array_diff(array_map('intval', $customerGroup->id_shop_list), $previousShopIds));
        if (!empty($addedShopIds)) {
            // The switches also apply to the shops added within the constraint, unless they were read from no shop at all
            $addedSwitchedShopIds = empty($switchedShopIds) ? [] : array_values(array_intersect($addedShopIds, $constraintShopIds));
            if (!empty($addedSwitchedShopIds)) {
                $this->customerGroupRepository->setAuthorizedModules($groupId, $this->getModuleIds($command), $addedSwitchedShopIds);
            }
            // Like on creation, the other shops added to the group authorize every installed module
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                $this->moduleRepository->getInstalledModuleIds(),
                array_values(array_diff($addedShopIds, $addedSwitchedShopIds))
            );
            $modulesChanged = true;
        }

        if ($modulesChanged) {
            // The front office caches the modules executed per hook, filtered on the customer groups
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
        }
    }

    /**
     * Only the modules switched on or off are applied, so the differences between the shops are kept.
     *
     * @param int[] $moduleIds
     * @param int[] $shopIds
     */
    private function applySwitchedModules(int $groupId, array $moduleIds, array $shopIds): bool
    {
        if (empty($shopIds)) {
            return false;
        }
        $previousModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds($groupId, $shopIds);
        $addedModuleIds = array_diff($moduleIds, $previousModuleIds);
        $removedModuleIds = array_diff($previousModuleIds, $moduleIds);
        if (empty($addedModuleIds) && empty($removedModuleIds)) {
            return false;
        }

        foreach ($shopIds as $shopId) {
            $shopModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds($groupId, [$shopId]);
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                array_values(array_diff(array_unique(array_merge($shopModuleIds, $addedModuleIds)), $removedModuleIds)),
                [$shopId]
            );
        }

        return true;
    }

    /**
     * @return int[]
     */
    private function getModuleIds(EditCustomerGroupCommand $command): array
    {
        return array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds() ?? []);
    }
}

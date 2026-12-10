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
        private readonly CategoryReductionRepository $categoryReductionRepository,
        private readonly ShopRepository $shopRepository,
        private readonly ModuleRepository $moduleRepository,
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
            $customerGroup->id_shop_list = array_map(fn (ShopId $shopId) => $shopId->getValue(), $command->getShopIds());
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

        $this->customerGroupRepository->partialUpdate($customerGroup, $propertiesToUpdate);

        if (null !== $command->getCategoryReductions()) {
            $reductionPercents = [];
            foreach ($command->getCategoryReductions() as $categoryReduction) {
                $reductionPercents[$categoryReduction->getCategoryId()->getValue()] = $categoryReduction->getReductionPercent();
            }
            $this->categoryReductionRepository->setCategoryReductions($command->getCustomerGroupId()->getValue(), $reductionPercents);
        }
        $groupId = $command->getCustomerGroupId()->getValue();
        $modulesChanged = false;
        // Like on creation, the shops added to the group authorize every installed module
        $addedShopIds = array_values(array_diff(array_map('intval', $customerGroup->id_shop_list), $previousShopIds));
        if (!empty($addedShopIds)) {
            $this->customerGroupRepository->setAuthorizedModules($groupId, $this->moduleRepository->getInstalledModuleIds(), $addedShopIds);
            $modulesChanged = true;
        }
        if (null !== $command->getAuthorizedModuleIds() && null !== $command->getAuthorizedModulesShopConstraint()) {
            $modulesChanged = $this->updateAuthorizedModules(
                $groupId,
                array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds()),
                $this->shopRepository->getAssociatedShopIds($command->getAuthorizedModulesShopConstraint()),
                $previousShopIds,
                array_map('intval', $customerGroup->id_shop_list)
            ) || $modulesChanged;
        }
        if ($modulesChanged) {
            // The front office caches the modules executed per hook, filtered on the customer groups
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
        }
    }

    /**
     * The submitted list is compared with the one the group had on the shops of the constraint (the modules
     * authorized on at least one of them), and only the modules switched on or off are applied to each shop,
     * so the differences between the shops are kept.
     *
     * @param int[] $moduleIds
     * @param int[] $constraintShopIds
     * @param int[] $previousShopIds
     * @param int[] $groupShopIds
     *
     * @return bool whether the authorized modules changed
     */
    private function updateAuthorizedModules(int $groupId, array $moduleIds, array $constraintShopIds, array $previousShopIds, array $groupShopIds): bool
    {
        $previousModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds(
            $groupId,
            array_values(array_intersect($previousShopIds, $constraintShopIds))
        );
        $addedModuleIds = array_diff($moduleIds, $previousModuleIds);
        $removedModuleIds = array_diff($previousModuleIds, $moduleIds);
        if (empty($addedModuleIds) && empty($removedModuleIds)) {
            return false;
        }

        foreach (array_intersect($groupShopIds, $constraintShopIds) as $shopId) {
            $shopModuleIds = $this->customerGroupRepository->getAuthorizedModuleIds($groupId, [$shopId]);
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                array_values(array_diff(array_unique(array_merge($shopModuleIds, $addedModuleIds)), $removedModuleIds)),
                [$shopId]
            );
        }

        return true;
    }
}

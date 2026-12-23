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
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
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
        private readonly EmployeeContext $employeeContext,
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
            $shopIds = array_values(array_unique(array_map(fn (ShopId $shopId) => $shopId->getValue(), $command->getShopIds())));
            $this->customerGroupValidator->assertEmployeeCanAccessShops($shopIds);
            $customerGroup->id_shop_list = array_values(array_unique(array_merge($shopIds, $this->getShopIdsHiddenFromEmployee($previousShopIds))));
        } else {
            // We force the id_shop_list with the currently associated values or the associations will be messed with whatever is in the legacy context
            $customerGroup->id_shop_list = $previousShopIds;
        }
        $addedShopIds = array_diff($customerGroup->id_shop_list, $previousShopIds);
        $removedShopIds = array_diff($previousShopIds, $customerGroup->id_shop_list);

        $this->customerGroupValidator->validate($customerGroup);
        if (null !== $command->getCategoryReductions()) {
            $this->customerGroupValidator->validateCategoryReductions($command->getCategoryReductions());
        }
        if (null !== $command->getAuthorizedModulesShopId()) {
            $this->customerGroupValidator->assertModulesShopIsAssociated($command->getAuthorizedModulesShopId(), $customerGroup->id_shop_list);
            $this->customerGroupValidator->validateModules($command->getAuthorizedModuleIds());
        }

        $groupId = $command->getCustomerGroupId()->getValue();
        if (null !== $command->getCategoryReductions()) {
            $this->categoryReductionRepository->setCategoryReductions($groupId, $command->getCategoryReductions());
        }
        $this->customerGroupRepository->partialUpdate($customerGroup, $propertiesToUpdate);

        // Like on creation, the shops added to the group authorize every installed module
        foreach ($addedShopIds as $shopId) {
            $this->customerGroupRepository->setAuthorizedModules($groupId, $shopId, $this->moduleRepository->getInstalledModuleIds());
        }
        foreach ($removedShopIds as $shopId) {
            $this->customerGroupRepository->setAuthorizedModules($groupId, $shopId, []);
        }
        if (null !== $command->getAuthorizedModulesShopId()) {
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                $command->getAuthorizedModulesShopId()->getValue(),
                array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds())
            );
        }

        if (!empty($addedShopIds) || !empty($removedShopIds) || null !== $command->getAuthorizedModulesShopId()) {
            // The front office caches the modules executed per hook, filtered on the customer groups
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
        }
    }

    /**
     * The back office does not show the shops the employee has no access to, so their association is kept.
     * Without an employee (Admin API), the shop list is the expected final state.
     *
     * @param int[] $shopIds
     *
     * @return int[]
     */
    private function getShopIdsHiddenFromEmployee(array $shopIds): array
    {
        if (null === $this->employeeContext->getEmployee()) {
            return [];
        }

        return array_filter($shopIds, fn (int $shopId): bool => !$this->employeeContext->hasAuthorizationOnShop($shopId));
    }
}

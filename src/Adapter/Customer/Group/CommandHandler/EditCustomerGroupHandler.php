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
            $this->customerGroupRepository->setAuthorizedModules(
                $groupId,
                array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds()),
                array_values(array_intersect(
                    array_map('intval', $customerGroup->id_shop_list),
                    $this->shopRepository->getAssociatedShopIds($command->getAuthorizedModulesShopConstraint())
                ))
            );
            $modulesChanged = true;
        }
        if ($modulesChanged) {
            // The front office caches the modules executed per hook, filtered on the customer groups
            Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');
        }
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\CommandHandler;

use Cache;
use Group as CustomerGroup;
use Hook;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CommandHandler\AddCustomerGroupHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShopBundle\Entity\Repository\ModuleRepository;

#[AsCommandHandler]
class AddCustomerGroupHandler implements AddCustomerGroupHandlerInterface
{
    public function __construct(
        private readonly CustomerGroupValidator $customerGroupValidator,
        private readonly GroupRepository $customerGroupRepository,
        private readonly ModuleRepository $moduleRepository,
    ) {
    }

    public function handle(AddCustomerGroupCommand $command): GroupId
    {
        $customerGroup = new CustomerGroup();
        $customerGroup->name = $command->getLocalizedNames();
        $customerGroup->reduction = (string) $command->getReductionPercent();
        $customerGroup->price_display_method = (int) $command->displayPriceTaxExcluded();
        $customerGroup->show_prices = $command->showPrices();
        $customerGroup->id_shop_list = array_values(array_unique(array_map(fn (ShopId $shopId): int => $shopId->getValue(), $command->getShopIds())));

        $this->customerGroupValidator->validate($customerGroup);
        $this->customerGroupValidator->assertEmployeeCanAccessShops($customerGroup->id_shop_list);

        $groupId = $this->customerGroupRepository->create($customerGroup);

        // Like the legacy page, a new group is authorized to use every installed module
        $installedModuleIds = $this->moduleRepository->getInstalledModuleIds();
        foreach ($customerGroup->id_shop_list as $shopId) {
            $this->customerGroupRepository->setAuthorizedModules($groupId->getValue(), $shopId, $installedModuleIds);
        }
        // The front office caches the modules executed per hook, filtered on the customer groups
        Cache::clean(Hook::MODULE_LIST_BY_HOOK_KEY . '*');

        return $groupId;
    }
}

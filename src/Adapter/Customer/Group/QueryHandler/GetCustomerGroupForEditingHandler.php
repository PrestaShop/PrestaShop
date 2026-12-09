<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\QueryHandler;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\CategoryReductionRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryHandler\GetCustomerGroupForEditingHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;

#[AsQueryHandler]
class GetCustomerGroupForEditingHandler implements GetCustomerGroupForEditingHandlerInterface
{
    public function __construct(
        private readonly GroupRepository $customerGroupRepository,
        private readonly CategoryReductionRepository $categoryReductionRepository,
        private readonly ShopRepository $shopRepository,
    ) {
    }

    /**
     * @param GetCustomerGroupForEditing $query
     *
     * @return EditableCustomerGroup
     *
     * @throws GroupNotFoundException
     */
    public function handle(GetCustomerGroupForEditing $query): EditableCustomerGroup
    {
        $customerGroupId = $query->getCustomerGroupId();
        $customerGroup = $this->customerGroupRepository->get($customerGroupId);
        $shopIds = $customerGroup->getAssociatedShops();
        $moduleShopIds = array_map('intval', $shopIds);
        if (null !== $query->getShopConstraint()) {
            $moduleShopIds = array_values(array_intersect(
                $moduleShopIds,
                $this->shopRepository->getAssociatedShopIds($query->getShopConstraint())
            ));
        }

        $categoryReductions = $this->categoryReductionRepository->getCategoryReductions($customerGroupId->getValue());

        return new EditableCustomerGroup(
            $customerGroupId->getValue(),
            $customerGroup->name,
            new DecimalNumber($customerGroup->reduction),
            (bool) $customerGroup->price_display_method,
            (bool) $customerGroup->show_prices,
            $shopIds,
            array_map(
                static fn (int $categoryId, DecimalNumber $reductionPercent): EditableCategoryReduction => new EditableCategoryReduction($categoryId, $reductionPercent),
                array_keys($categoryReductions),
                $categoryReductions
            ),
            $this->customerGroupRepository->getAuthorizedModuleIds($customerGroupId->getValue(), $moduleShopIds)
        );
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Validate;

use Group as CustomerGroup;
use PrestaShop\PrestaShop\Adapter\AbstractObjectModelValidator;
use PrestaShop\PrestaShop\Adapter\Category\Repository\CategoryRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Module\Repository\ModuleRepository;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;

class CustomerGroupValidator extends AbstractObjectModelValidator
{
    public function __construct(
        private readonly ShopRepository $shopRepository,
        private readonly GroupRepository $groupRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly ModuleRepository $moduleRepository,
        private readonly EmployeeContext $employeeContext,
    ) {
    }

    /**
     * @param CategoryReduction[] $categoryReductions
     *
     * @throws CategoryNotFoundException
     */
    public function validateCategoryReductions(array $categoryReductions): void
    {
        foreach ($categoryReductions as $categoryReduction) {
            $this->categoryRepository->assertCategoryExists($categoryReduction->getCategoryId());
        }
    }

    /**
     * @param ModuleId[] $moduleIds
     *
     * @throws ModuleNotFoundException
     */
    public function validateModules(array $moduleIds): void
    {
        foreach ($moduleIds as $moduleId) {
            $this->moduleRepository->assertModuleExists($moduleId);
        }
    }

    /**
     * @param int[] $groupShopIds
     *
     * @throws GroupConstraintException
     */
    public function assertModulesShopIsAssociated(ShopId $shopId, array $groupShopIds): void
    {
        if (!in_array($shopId->getValue(), array_map(intval(...), $groupShopIds), true)) {
            throw new GroupConstraintException(
                sprintf('The modules cannot be set for shop #%d, the group is not associated to it', $shopId->getValue()),
                GroupConstraintException::MODULES_SHOP_NOT_ASSOCIATED
            );
        }
    }

    /**
     * Without an employee (Admin API), the shops are not restricted.
     *
     * @param int[] $shopIds
     *
     * @throws GroupConstraintException
     */
    public function assertEmployeeCanAccessShops(array $shopIds): void
    {
        if (null === $this->employeeContext->getEmployee()) {
            return;
        }

        foreach ($shopIds as $shopId) {
            if (!$this->employeeContext->hasAuthorizationOnShop((int) $shopId)) {
                throw new GroupConstraintException(
                    sprintf('The employee has no access to shop #%d', $shopId),
                    GroupConstraintException::UNAUTHORIZED_SHOP
                );
            }
        }
    }

    /**
     * @throws CannotDeleteGroupException
     */
    public function assertIsNotDefaultGroup(GroupId $groupId): void
    {
        if ($this->groupRepository->isUsedAsDefaultGroup($groupId->getValue())) {
            throw new CannotDeleteGroupException(
                sprintf('Customer group #%d is used as a default group and cannot be deleted', $groupId->getValue()),
                CannotDeleteGroupException::GROUP_USED_AS_DEFAULT
            );
        }
    }

    /**
     * The front office of a shop relies on its default groups, inherited from the shop group or all shops included.
     *
     * @param int[] $removedShopIds
     *
     * @throws GroupConstraintException
     */
    public function assertIsNotDefaultGroupOfRemovedShops(GroupId $groupId, array $removedShopIds): void
    {
        foreach ($removedShopIds as $shopId) {
            if (in_array($groupId->getValue(), $this->groupRepository->getDefaultGroupIds(ShopConstraint::shop($shopId)), true)) {
                throw new GroupConstraintException(
                    sprintf('Customer group #%d is a default group of shop #%d and cannot be removed from it', $groupId->getValue(), $shopId),
                    GroupConstraintException::DEFAULT_GROUP_SHOP_REMOVED
                );
            }
        }
    }

    /**
     * Like the legacy page, the group must be associated to at least one shop of the constraint.
     *
     * @throws GroupNotFoundException
     * @throws GroupConstraintException
     */
    public function assertCanBeDefaultGroup(GroupId $groupId, ShopConstraint $shopConstraint): void
    {
        $this->groupRepository->assertGroupExists($groupId);

        $shopIds = $this->shopRepository->getAssociatedShopIds($shopConstraint);
        $commonShopIds = array_intersect($shopIds, $this->groupRepository->getAssociatedShopIds($groupId->getValue()));
        if (empty($commonShopIds)) {
            throw new GroupConstraintException(
                sprintf(
                    'Customer group #%d is not associated to any of the shop(s) %s',
                    $groupId->getValue(),
                    implode(', ', $shopIds)
                ),
                GroupConstraintException::GROUP_NOT_ASSOCIATED_TO_SHOP
            );
        }
    }

    /**
     * @param CustomerGroup $customerGroup
     *
     * @return void
     *
     * @throws GroupConstraintException
     */
    public function validate(CustomerGroup $customerGroup): void
    {
        $this->validateThereIsAtLeastOneShop($customerGroup->id_shop_list);
        $this->validateShopsExists($customerGroup->id_shop_list);
        $this->validateGroupNames($customerGroup->name);
        $this->validatePriceDisplayMethod($customerGroup->price_display_method);
    }

    /**
     * @param array $shopIds
     *
     * @return void
     *
     * @throws GroupConstraintException
     */
    private function validateThereIsAtLeastOneShop(array $shopIds): void
    {
        if (empty($shopIds)) {
            throw new GroupConstraintException(
                'Customer group must be associated with at least one shop',
                GroupConstraintException::EMPTY_SHOP_LIST
            );
        }
    }

    /**
     * @param array $shopIds
     *
     * @return void
     */
    private function validateShopsExists(array $shopIds): void
    {
        foreach ($shopIds as $shopId) {
            $this->shopRepository->assertShopExists(new ShopId($shopId));
        }
    }

    /**
     * @param int $priceDisplayMethod
     *
     * @return void
     *
     * @throws GroupConstraintException
     */
    private function validatePriceDisplayMethod(int $priceDisplayMethod): void
    {
        switch ($priceDisplayMethod) {
            case CustomerGroup::PRICE_DISPLAY_METHOD_TAX_INCL:
            case CustomerGroup::PRICE_DISPLAY_METHOD_TAX_EXCL:
                return;
            default:
                throw new GroupConstraintException(
                    sprintf('Invalid price display method "%s"', $priceDisplayMethod),
                    GroupConstraintException::INVALID_PRICE_DISPLAY_METHOD
                );
        }
    }

    /**
     * @param string[] $names
     *
     * @return void
     *
     * @throws GroupConstraintException
     */
    private function validateGroupNames(array $names): void
    {
        if (empty($names)) {
            throw new GroupConstraintException(
                'Customer group name cannot be empty',
                GroupConstraintException::EMPTY_NAME
            );
        }
        foreach ($names as $name) {
            $this->validateGroupName($name);
        }
    }

    /**
     * @param string $name
     *
     * @return void
     *
     * @throws GroupConstraintException
     */
    private function validateGroupName(string $name): void
    {
        if (mb_strlen($name) > 32) {
            throw new GroupConstraintException(
                sprintf('Customer group name cannot be longer than 32 characters. Got "%s"', $name),
                GroupConstraintException::NAME_TOO_LONG
            );
        }
        if (1 !== preg_match('/^[^<>{}]*$/u', $name)) {
            throw new GroupConstraintException(
                'Customer group name cannot contain these characters: < > = { }',
                GroupConstraintException::INVALID_NAME
            );
        }
    }
}

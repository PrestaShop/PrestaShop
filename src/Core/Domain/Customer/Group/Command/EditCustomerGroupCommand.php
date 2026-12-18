<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;

class EditCustomerGroupCommand
{
    private GroupId $customerGroupId;

    /**
     * @var string[]|null
     */
    private ?array $localizedNames = null;

    private ?DecimalNumber $reductionPercent = null;

    private ?bool $displayPriceTaxExcluded = null;

    private ?bool $showPrice = null;

    /**
     * @var ShopId[]|null
     */
    private ?array $shopIds = null;

    /**
     * @var CategoryReduction[]|null
     */
    private ?array $categoryReductions = null;

    /**
     * @var ModuleId[]|null
     */
    private ?array $authorizedModuleIds = null;

    private ?ShopConstraint $authorizedModulesShopConstraint = null;

    public function __construct(int $customerGroupId)
    {
        $this->customerGroupId = new GroupId($customerGroupId);
    }

    public function getCustomerGroupId(): GroupId
    {
        return $this->customerGroupId;
    }

    public function getLocalizedNames(): ?array
    {
        return $this->localizedNames;
    }

    public function setLocalizedNames(array $localizedNames): self
    {
        $this->localizedNames = $localizedNames;

        return $this;
    }

    public function getReductionPercent(): ?DecimalNumber
    {
        return $this->reductionPercent;
    }

    public function setReductionPercent(DecimalNumber $reductionPercent): self
    {
        if ($reductionPercent->isLowerThanZero() || $reductionPercent->isGreaterThan(new DecimalNumber('100'))) {
            throw new GroupConstraintException(
                'Reduction percent must be between 0 and 100',
                GroupConstraintException::INVALID_REDUCTION
            );
        }
        $this->reductionPercent = $reductionPercent;

        return $this;
    }

    public function displayPriceTaxExcluded(): ?bool
    {
        return $this->displayPriceTaxExcluded;
    }

    public function setDisplayPriceTaxExcluded(bool $displayPriceTaxExcluded): self
    {
        $this->displayPriceTaxExcluded = $displayPriceTaxExcluded;

        return $this;
    }

    public function showPrice(): ?bool
    {
        return $this->showPrice;
    }

    public function setShowPrice(bool $showPrice): self
    {
        $this->showPrice = $showPrice;

        return $this;
    }

    public function getShopIds(): ?array
    {
        return $this->shopIds;
    }

    /**
     * @param int[] $shopIds
     *
     * @return $this
     */
    public function setShopIds(array $shopIds): self
    {
        $this->shopIds = array_map(function (int $shopId) {
            return new ShopId($shopId);
        }, $shopIds);

        return $this;
    }

    /**
     * @return CategoryReduction[]|null
     */
    public function getCategoryReductions(): ?array
    {
        return $this->categoryReductions;
    }

    /**
     * Replaces all the category reductions of the group.
     *
     * @param array<int, array{categoryId: int, reduction: string}> $categoryReductions
     *
     * @throws GroupConstraintException
     */
    public function setCategoryReductions(array $categoryReductions): self
    {
        $this->categoryReductions = CategoryReduction::fromList($categoryReductions);

        return $this;
    }

    /**
     * @return ModuleId[]|null
     */
    public function getAuthorizedModuleIds(): ?array
    {
        return $this->authorizedModuleIds;
    }

    public function getAuthorizedModulesShopConstraint(): ?ShopConstraint
    {
        return $this->authorizedModulesShopConstraint;
    }

    /**
     * Like GetCustomerGroupForEditing with the same constraint, the list holds the modules authorized on at least one
     * shop of the constraint the group is associated to: the modules added to it are authorized on each of these
     * shops, the modules removed from it are removed from each of them, the others stay as they are on each shop.
     *
     * @param int[] $moduleIds
     */
    public function setAuthorizedModuleIds(array $moduleIds, ShopConstraint $shopConstraint): self
    {
        $this->authorizedModuleIds = array_map(
            static fn (int $moduleId): ModuleId => new ModuleId($moduleId),
            array_values(array_unique($moduleIds))
        );
        $this->authorizedModulesShopConstraint = $shopConstraint;

        return $this;
    }
}

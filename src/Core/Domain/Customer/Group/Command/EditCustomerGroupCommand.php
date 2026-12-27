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

    private ?bool $showPrices = null;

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

    private ?ShopId $authorizedModulesShopId = null;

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

    public function showPrices(): ?bool
    {
        return $this->showPrices;
    }

    public function setShowPrices(bool $showPrices): self
    {
        $this->showPrices = $showPrices;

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
        $this->shopIds = array_map(function (int $shopId): ShopId {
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

    public function getAuthorizedModulesShopId(): ?ShopId
    {
        return $this->authorizedModulesShopId;
    }

    /**
     * Replaces the modules authorized on one shop the group is associated to, the other shops are left as they are.
     *
     * @param int[] $moduleIds
     */
    public function setAuthorizedModuleIds(int $shopId, array $moduleIds): self
    {
        $this->authorizedModulesShopId = new ShopId($shopId);
        $this->authorizedModuleIds = array_map(
            static fn (int $moduleId): ModuleId => new ModuleId($moduleId),
            array_values(array_unique($moduleIds))
        );

        return $this;
    }
}

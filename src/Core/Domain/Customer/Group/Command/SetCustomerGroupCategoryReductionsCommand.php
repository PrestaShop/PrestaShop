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

/**
 * Replaces all the category reductions of a customer group.
 */
final class SetCustomerGroupCategoryReductionsCommand
{
    private GroupId $customerGroupId;

    /**
     * @var CategoryReduction[]
     */
    private array $categoryReductions;

    /**
     * @param array<int, array{category_id: int, reduction: string}> $categoryReductions
     */
    public function __construct(int $customerGroupId, array $categoryReductions)
    {
        $this->customerGroupId = new GroupId($customerGroupId);

        $reductionsByCategoryId = [];
        foreach ($categoryReductions as $categoryReduction) {
            $categoryId = (int) $categoryReduction['category_id'];
            if (isset($reductionsByCategoryId[$categoryId])) {
                throw new GroupConstraintException(
                    sprintf('Category #%d has more than one reduction', $categoryId),
                    GroupConstraintException::DUPLICATE_CATEGORY_REDUCTION
                );
            }
            $reductionsByCategoryId[$categoryId] = new CategoryReduction(
                $categoryId,
                new DecimalNumber((string) $categoryReduction['reduction'])
            );
        }
        $this->categoryReductions = array_values($reductionsByCategoryId);
    }

    public function getCustomerGroupId(): GroupId
    {
        return $this->customerGroupId;
    }

    /**
     * @return CategoryReduction[]
     */
    public function getCategoryReductions(): array
    {
        return $this->categoryReductions;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\CategoryId;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;

/**
 * Discount percentage applied to the products of a category for the members of a customer group.
 */
final class CategoryReduction
{
    private readonly CategoryId $categoryId;

    public function __construct(
        int $categoryId,
        private readonly DecimalNumber $reductionPercent,
    ) {
        $this->categoryId = new CategoryId($categoryId);
        if ($reductionPercent->isLowerThanZero() || $reductionPercent->isGreaterThan(new DecimalNumber('100'))) {
            throw new GroupConstraintException(
                sprintf('Category reduction percent must be between 0 and 100, got %s', $reductionPercent),
                GroupConstraintException::INVALID_CATEGORY_REDUCTION
            );
        }
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function getReductionPercent(): DecimalNumber
    {
        return $this->reductionPercent;
    }
}

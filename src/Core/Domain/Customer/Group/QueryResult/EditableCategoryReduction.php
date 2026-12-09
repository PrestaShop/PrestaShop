<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult;

use PrestaShop\Decimal\DecimalNumber;

final class EditableCategoryReduction
{
    public function __construct(
        private readonly int $categoryId,
        private readonly DecimalNumber $reductionPercent,
    ) {
    }

    public function getCategoryId(): int
    {
        return $this->categoryId;
    }

    public function getReductionPercent(): DecimalNumber
    {
        return $this->reductionPercent;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command;

use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class RegenerateThumbnailsBatchCommand
{
    public function __construct(
        public readonly string $runId,
        public readonly int $employeeId,
        public readonly int $sequence,
        public readonly int $limit,
        public readonly ShopConstraint $shopConstraint,
        public readonly int $shopId,
    ) {
    }
}

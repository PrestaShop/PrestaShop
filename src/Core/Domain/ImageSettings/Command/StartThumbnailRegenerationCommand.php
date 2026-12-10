<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command;

use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

final class StartThumbnailRegenerationCommand
{
    public function __construct(
        public readonly string $requestId,
        public readonly int $employeeId,
        public readonly string $image,
        public readonly int $imageTypeId,
        public readonly bool $erasePreviousImages,
        public readonly ShopConstraint $shopConstraint,
        public readonly int $shopId,
    ) {
    }
}

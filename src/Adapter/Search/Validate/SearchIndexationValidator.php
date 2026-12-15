<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\Validate;

use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopGroupRepository;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationInvalidContextException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchIndexationShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopGroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;

/**
 * Checks the shop context of the search indexation and of its count, so both answer the same for an unknown or
 * unsupported shop context.
 */
final class SearchIndexationValidator
{
    public function __construct(
        private readonly ShopRepository $shopRepository,
        private readonly ShopGroupRepository $shopGroupRepository,
    ) {
    }

    /**
     * A list of shops is refused: the indexation and its count only run on one shop, one shop group or all shops.
     *
     * @throws SearchIndexationInvalidContextException
     * @throws SearchIndexationShopNotFoundException
     * @throws SearchIndexationShopGroupNotFoundException
     */
    public function assertShopConstraintIsValid(ShopConstraint $shopConstraint): void
    {
        if ($shopConstraint instanceof ShopCollection && $shopConstraint->hasShopIds()) {
            throw new SearchIndexationInvalidContextException('The search indexation does not support a list of shops.');
        }

        $shopId = $shopConstraint->getShopId();
        if ($shopId instanceof ShopId) {
            try {
                $this->shopRepository->assertShopExists($shopId);
            } catch (ShopNotFoundException) {
                throw new SearchIndexationShopNotFoundException($shopId);
            }
        }

        $shopGroupId = $shopConstraint->getShopGroupId();
        if ($shopGroupId instanceof ShopGroupId) {
            try {
                $this->shopGroupRepository->assertShopGroupExists($shopGroupId);
            } catch (ShopGroupNotFoundException) {
                throw new SearchIndexationShopGroupNotFoundException($shopGroupId);
            }
        }
    }
}

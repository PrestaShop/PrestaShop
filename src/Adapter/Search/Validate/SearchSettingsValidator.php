<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\Validate;

use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopGroupRepository;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\InvalidShopConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopGroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Checks the shop constraint the search settings are read or written for.
 */
final class SearchSettingsValidator
{
    public function __construct(
        private readonly ShopRepository $shopRepository,
        private readonly ShopGroupRepository $shopGroupRepository,
    ) {
    }

    /**
     * The settings are configuration values, stored for all shops, a shop group or a shop: a list of shops has no
     * storage of its own, it would silently read or write the all shops values.
     *
     * @throws InvalidShopConstraintException
     * @throws ShopNotFoundException
     * @throws ShopGroupNotFoundException
     */
    public function assertShopConstraintIsSupported(ShopConstraint $shopConstraint): void
    {
        if ($shopConstraint instanceof ShopCollection && $shopConstraint->hasShopIds()) {
            throw new InvalidShopConstraintException('The search settings can be read and updated for all shops, a shop group or a shop, not for a list of shops.');
        }

        if (null !== $shopConstraint->getShopId()) {
            $this->shopRepository->assertShopExists($shopConstraint->getShopId());
        }

        if (null !== $shopConstraint->getShopGroupId()) {
            $this->shopGroupRepository->assertShopGroupExists($shopConstraint->getShopGroupId());
        }
    }
}

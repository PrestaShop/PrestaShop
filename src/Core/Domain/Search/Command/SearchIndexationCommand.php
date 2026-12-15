<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Search\Command;

use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Triggers search indexation.
 */
class SearchIndexationCommand
{
    private bool $full;

    private ?ProductId $productId;

    private ShopConstraint $shopConstraint;

    /**
     * @param int|ProductId|null $productId the id of the product to index, every product when null; passing a
     *                                      ProductId is deprecated since 9.3.0, pass its int value instead
     *
     * @throws ProductConstraintException when the product id is not positive
     */
    public function __construct(
        bool $full = false,
        ?ShopConstraint $shopConstraint = null,
        int|ProductId|null $productId = null,
    ) {
        $this->full = $full;
        $this->shopConstraint = $shopConstraint ?? ShopConstraint::allShops();
        if ($productId instanceof ProductId) {
            @trigger_error(
                sprintf('Passing a %s to %s is deprecated since 9.3.0, pass its int value instead.', ProductId::class, self::class),
                E_USER_DEPRECATED
            );
        }
        $this->productId = is_int($productId) ? new ProductId($productId) : $productId;
    }

    /**
     * Indicates if full reindex is requested.
     */
    public function isFull(): bool
    {
        return $this->full;
    }

    /**
     * Returns shop constraint for indexation.
     */
    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }

    /**
     * Return product id for indexation
     */
    public function getProductId(): ?ProductId
    {
        return $this->productId;
    }
}

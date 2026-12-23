<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Product;

interface CatalogProductTypesCheckerInterface
{
    /**
     * Whether the catalog contains products of at least two different types (products without a type are ignored).
     */
    public function hasSeveralProductTypes(): bool;
}

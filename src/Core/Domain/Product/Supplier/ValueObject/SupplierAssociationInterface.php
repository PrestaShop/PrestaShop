<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Product\Supplier\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationIdInterface;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Supplier\ValueObject\SupplierId;
use Stringable;

interface SupplierAssociationInterface extends Stringable
{
    public function getProductId(): ?ProductId;

    public function getCombinationId(): CombinationIdInterface;

    public function getSupplierId(): SupplierId;

    public function getProductSupplierId(): ?ProductSupplierId;
}

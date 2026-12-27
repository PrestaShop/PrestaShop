<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Product\Supplier\QueryResult;

/**
 * Transfers product supplier for editing data
 */
class ProductSupplierForEditing
{
    /**
     * @var int
     */
    private $productSupplierId;

    /**
     * @var int
     */
    private $productId;

    /**
     * @var int
     */
    private $supplierId;

    /**
     * @var string
     */
    private $supplierName;

    /**
     * @var string
     */
    private $reference;

    /**
     * @var string
     */
    private $priceTaxExcluded;

    /**
     * @var int
     */
    private $currencyId;

    /**
     * @var int|null
     */
    private $combinationId;

    /**
     * @param int $productSupplierId ProductSupplier entity record id
     * @param int $productId the associated product id
     * @param int $supplierId the associated supplier id
     * @param string $reference the reference for this product supplier
     * @param string $priceTaxExcluded
     * @param int $currencyId
     * @param int|null $combinationId
     */
    public function __construct(
        int $productSupplierId,
        int $productId,
        int $supplierId,
        string $supplierName,
        string $reference,
        string $priceTaxExcluded,
        int $currencyId,
        ?int $combinationId = null
    ) {
        $this->productSupplierId = $productSupplierId;
        $this->productId = $productId;
        $this->supplierId = $supplierId;
        $this->supplierName = $supplierName;
        $this->reference = $reference;
        $this->priceTaxExcluded = $priceTaxExcluded;
        $this->currencyId = $currencyId;
        $this->combinationId = $combinationId;
    }

    public function getProductSupplierId(): int
    {
        return $this->productSupplierId;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getSupplierId(): int
    {
        return $this->supplierId;
    }

    public function getSupplierName(): string
    {
        return $this->supplierName;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getPriceTaxExcluded(): string
    {
        return $this->priceTaxExcluded;
    }

    public function getCurrencyId(): int
    {
        return $this->currencyId;
    }

    public function getCombinationId(): ?int
    {
        return $this->combinationId;
    }
}

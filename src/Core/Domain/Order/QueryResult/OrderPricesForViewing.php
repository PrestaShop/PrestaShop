<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\Order\QueryResult;

use PrestaShop\Decimal\DecimalNumber;

class OrderPricesForViewing
{
    /**
     * @var string
     */
    private $productsPriceFormatted;

    /**
     * @var string
     */
    private $discountsAmountFormatted;

    /**
     * @var string
     */
    private $wrappingPriceFormatted;

    /**
     * @var string
     */
    private $shippingPriceFormatted;

    /**
     * @var string
     */
    private $shippingRefundableAmountFormatted;

    /**
     * @var string
     */
    private $taxesAmountFormatted;

    /**
     * @var string
     */
    private $totalAmountFormatted;

    /**
     * @var DecimalNumber
     */
    private $productsPriceRaw;

    /**
     * @var DecimalNumber
     */
    private $discountsAmountRaw;
    /**
     * @var DecimalNumber
     */
    private $wrappingPriceRaw;

    /**
     * @var DecimalNumber
     */
    private $shippingPriceRaw;

    /**
     * @var DecimalNumber
     */
    private $shippingRefundableAmountRaw;

    /**
     * @var DecimalNumber
     */
    private $taxesAmountRaw;

    /**
     * @var DecimalNumber
     */
    private $totalAmountRaw;

    public function __construct(
        DecimalNumber $productsPriceRaw,
        DecimalNumber $discountsAmountRaw,
        DecimalNumber $wrappingPriceRaw,
        DecimalNumber $shippingPriceRaw,
        DecimalNumber $shippingRefundableAmountRaw,
        DecimalNumber $taxesAmountRaw,
        DecimalNumber $totalAmountRaw,
        string $productsPrice,
        string $discountsAmount,
        string $wrappingPrice,
        string $shippingPrice,
        string $shippingRefundableAmount,
        string $taxesAmount,
        string $totalAmount
    ) {
        $this->productsPriceFormatted = $productsPrice;
        $this->discountsAmountFormatted = $discountsAmount;
        $this->wrappingPriceFormatted = $wrappingPrice;
        $this->shippingPriceFormatted = $shippingPrice;
        $this->shippingRefundableAmountFormatted = $shippingRefundableAmount;
        $this->taxesAmountFormatted = $taxesAmount;
        $this->totalAmountFormatted = $totalAmount;
        $this->productsPriceRaw = $productsPriceRaw;
        $this->discountsAmountRaw = $discountsAmountRaw;
        $this->wrappingPriceRaw = $wrappingPriceRaw;
        $this->shippingPriceRaw = $shippingPriceRaw;
        $this->shippingRefundableAmountRaw = $shippingRefundableAmountRaw;
        $this->taxesAmountRaw = $taxesAmountRaw;
        $this->totalAmountRaw = $totalAmountRaw;
    }

    public function getProductsPriceFormatted(): string
    {
        return $this->productsPriceFormatted;
    }

    /**
     * @return string
     */
    public function getDiscountsAmountFormatted(): ?string
    {
        return $this->discountsAmountFormatted;
    }

    /**
     * @return string
     */
    public function getWrappingPriceFormatted(): ?string
    {
        return $this->wrappingPriceFormatted;
    }

    /**
     * @return string
     */
    public function getShippingPriceFormatted(): ?string
    {
        return $this->shippingPriceFormatted;
    }

    /**
     * @return string
     */
    public function getShippingRefundableAmountFormatted(): ?string
    {
        return $this->shippingRefundableAmountFormatted;
    }

    public function getTaxesAmountFormatted(): string
    {
        return $this->taxesAmountFormatted;
    }

    public function getTotalAmountFormatted(): string
    {
        return $this->totalAmountFormatted;
    }

    public function getProductsPriceRaw(): DecimalNumber
    {
        return $this->productsPriceRaw;
    }

    public function getDiscountsAmountRaw(): DecimalNumber
    {
        return $this->discountsAmountRaw;
    }

    public function getWrappingPriceRaw(): DecimalNumber
    {
        return $this->wrappingPriceRaw;
    }

    public function getShippingPriceRaw(): DecimalNumber
    {
        return $this->shippingPriceRaw;
    }

    public function getShippingRefundableAmountRaw(): DecimalNumber
    {
        return $this->shippingRefundableAmountRaw;
    }

    public function getTaxesAmountRaw(): DecimalNumber
    {
        return $this->taxesAmountRaw;
    }

    public function getTotalAmountRaw(): DecimalNumber
    {
        return $this->totalAmountRaw;
    }
}

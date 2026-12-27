<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Order\Refund;

use OrderDetail;

/**
 * Container of all the necessary information for an order refund
 */
class OrderRefundSummary
{
    /**
     * @var OrderDetail[]
     */
    private $orderDetails;

    /**
     * @var array
     */
    private $productRefunds;

    /**
     * @var float
     */
    private $refundedAmount;

    /**
     * @var float
     */
    private $refundedShipping;

    /**
     * @var float
     */
    private $voucherAmount;

    /**
     * @var bool
     */
    private $voucherChosen;

    /**
     * @var bool
     */
    private $isTaxIncluded;

    /**
     * @var int
     */
    private $precision;

    /**
     * @param array $orderDetails
     * @param array $productRefunds
     * @param float $refundedAmount
     * @param float $refundedShipping
     * @param float $voucherAmount
     * @param bool $voucherChosen
     * @param bool $isTaxIncluded
     * @param int $precision
     */
    public function __construct(
        array $orderDetails,
        array $productRefunds,
        float $refundedAmount,
        float $refundedShipping,
        float $voucherAmount,
        bool $voucherChosen,
        bool $isTaxIncluded,
        int $precision
    ) {
        $this->orderDetails = $orderDetails;
        $this->productRefunds = $productRefunds;
        $this->refundedAmount = $refundedAmount;
        $this->refundedShipping = $refundedShipping;
        $this->voucherAmount = $voucherAmount;
        $this->voucherChosen = $voucherChosen;
        $this->isTaxIncluded = $isTaxIncluded;
        $this->precision = $precision;
    }

    /**
     * @return OrderDetail[]
     */
    public function getOrderDetails(): array
    {
        return $this->orderDetails;
    }

    public function getProductRefunds(): array
    {
        return $this->productRefunds;
    }

    public function getRefundedAmount(): float
    {
        return $this->refundedAmount;
    }

    public function getRefundedShipping(): float
    {
        return $this->refundedShipping;
    }

    public function getVoucherAmount(): float
    {
        return $this->voucherAmount;
    }

    public function isVoucherChosen(): bool
    {
        return $this->voucherChosen;
    }

    public function isTaxIncluded(): bool
    {
        return $this->isTaxIncluded;
    }

    public function getPrecision(): int
    {
        return $this->precision;
    }

    /**
     * @param int $orderDetailId
     */
    public function getOrderDetailById(int $orderDetailId): ?OrderDetail
    {
        return isset($this->orderDetails[$orderDetailId]) ? $this->orderDetails[$orderDetailId] : null;
    }
}

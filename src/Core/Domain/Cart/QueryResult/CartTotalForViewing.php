<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\Cart\QueryResult;

use LogicException;

/**
 * Holds displayed cart totals. A products-only query intentionally omits the full total.
 */
class CartTotalForViewing
{
    /**
     * @var float|null
     */
    private $total;

    /**
     * @var float
     */
    private $totalProducts;

    /**
     * @param float|null $total Null only when the full total was not requested
     * @param float $totalProducts
     */
    public function __construct($total, $totalProducts)
    {
        $this->total = $total;
        $this->totalProducts = $totalProducts;
    }

    /**
     * @return float
     */
    public function getTotal()
    {
        if ($this->total === null) {
            throw new LogicException('Full cart total was not requested.');
        }

        return $this->total;
    }

    /**
     * @return float
     */
    public function getTotalProducts()
    {
        return $this->totalProducts;
    }
}

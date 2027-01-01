/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import BigNumber from 'bignumber.js';

export interface RefundLine {
  price: number;
  quantity: number;
}

/**
 * Exact total of the refunded lines: with floats 1.20 + 2.40 is lower than 3.60.
 */
export default function sumRefundLines(lines: RefundLine[]): BigNumber {
  return lines.reduce((total, {price, quantity}) => {
    const lineAmount = new BigNumber(price).times(quantity);

    return lineAmount.isNaN() ? total : total.plus(lineAmount);
  }, new BigNumber(0));
}

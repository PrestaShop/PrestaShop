/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import {expect} from 'chai';
import sumRefundLines from '../../../js/pages/order/view/refund-amount';

const amounts = (...prices) => prices.map((price) => ({price, quantity: 1}));

describe('sumRefundLines', () => {
  [
    {lines: amounts(1.2, 2.4), voucher: 3.6, left: 0},
    {lines: amounts(1.5, 2.1), voucher: 3.6, left: 0},
    {lines: amounts(0.3, 0.3, 0.3), voucher: 0.9, left: 0},
    {lines: [{price: 1.2, quantity: 3}], voucher: 3.6, left: 0},
    {lines: amounts(1.2, 2.39), voucher: 3.6, left: -0.01},
    {lines: amounts(1.2, 2.41), voucher: 3.6, left: 0.01},
  ].forEach(({lines, voucher, left}) => {
    it(`leaves ${left} from ${JSON.stringify(lines)} once ${voucher} is deducted`, () => {
      expect(sumRefundLines(lines).minus(voucher).toNumber()).to.eql(left);
    });
  });

  it('ignores the lines without a valid amount or quantity', () => {
    const lines = [{price: NaN, quantity: 1}, {price: 5, quantity: NaN}, {price: 1.2, quantity: 1}];

    expect(sumRefundLines(lines).toNumber()).to.eql(1.2);
  });

  it('returns zero without any line', () => {
    expect(sumRefundLines([]).toNumber()).to.eql(0);
  });
});

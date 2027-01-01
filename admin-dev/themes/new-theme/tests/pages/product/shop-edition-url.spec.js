/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import {expect} from 'chai';
import getShopEditionUrl from '../../../js/pages/product/shop/shop-edition-url';

const baseUrl = 'http://localhost/admin-dev/index.php/sell/catalog/products/42/edit';

describe('getShopEditionUrl', () => {
  it('adds the shop context as the first query parameter when the URL has no query string', () => {
    expect(getShopEditionUrl('/admin-dev/index.php/sell/catalog/products/42/edit', '1', baseUrl))
      .to.equal('http://localhost/admin-dev/index.php/sell/catalog/products/42/edit?setShopContext=s-1');
  });

  it('appends the shop context to an existing query string', () => {
    expect(getShopEditionUrl('/admin-dev/index.php/sell/catalog/products/42/edit?_token=abc', '2', baseUrl))
      .to.equal('http://localhost/admin-dev/index.php/sell/catalog/products/42/edit?_token=abc&setShopContext=s-2');
  });

  it('replaces an existing shop context instead of duplicating it', () => {
    expect(getShopEditionUrl('/admin-dev/index.php/sell/catalog/products/42/edit?setShopContext=s-1', '3', baseUrl))
      .to.equal('http://localhost/admin-dev/index.php/sell/catalog/products/42/edit?setShopContext=s-3');
  });

  it('keeps an absolute edition URL on its own host', () => {
    expect(getShopEditionUrl('https://shop.example/admin/index.php/sell/catalog/products/7/edit', '4', baseUrl))
      .to.equal('https://shop.example/admin/index.php/sell/catalog/products/7/edit?setShopContext=s-4');
  });
});

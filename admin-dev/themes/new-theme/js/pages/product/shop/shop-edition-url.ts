/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

/**
 * Returns the edition URL with the shop context parameter, whether or not the URL already has a query string
 * (it has none when the security token in URLs is disabled).
 */
export default function getShopEditionUrl(editUrl: string, shopId: string, baseUrl: string): string {
  const url = new URL(editUrl, baseUrl);
  url.searchParams.set('setShopContext', `s-${shopId}`);

  return url.toString();
}

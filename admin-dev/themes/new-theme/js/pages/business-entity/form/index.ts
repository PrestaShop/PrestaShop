/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import BusinessEntityAddressCollection from '@pages/business-entity/form/business-entity-address-collection';
import BusinessEntityIdentifierCollection from '@pages/business-entity/form/business-entity-identifier-collection';
import DuplicateIdentifierCheck from '@pages/business-entity/form/duplicate-identifier-check';
import onReady from '@components/on-ready';

onReady(() => {
  new BusinessEntityAddressCollection();
  new DuplicateIdentifierCheck(new BusinessEntityIdentifierCollection());
});

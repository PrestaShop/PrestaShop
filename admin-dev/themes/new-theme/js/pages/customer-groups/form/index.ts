/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import FormSubmitButton from '@components/form-submit-button';
import CategoryReductionsManager from '@pages/customer-groups/form/category-reductions-manager';
import CustomerGroupFormMap from '@pages/customer-groups/form/customer-group-form-map';

const {$} = window;

$(() => {
  window.prestashop.component.initComponents(
    [
      'TranslatableInput',
    ],
  );

  if (document.querySelector(CustomerGroupFormMap.shopAssociationInput)) {
    new window.prestashop.component.ChoiceTree(CustomerGroupFormMap.shopAssociationInput).enableAutoCheckChildren();
  }

  if (document.querySelector(CustomerGroupFormMap.categoryReductions.container)) {
    new window.prestashop.component.ChoiceTree(CustomerGroupFormMap.categoryReductionPicker.tree);
    new CategoryReductionsManager();
  }

  new FormSubmitButton();
});

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

/**
 * Defines all selectors that are used in the customer group add/edit form.
 */
export default {
  shopAssociationInput: '#customer_group_shop_association',
  categoryReductions: {
    container: '.js-category-reductions',
    table: '.js-category-reductions-table',
    rows: '.js-category-reductions-rows',
    row: '.js-category-reduction-row',
    emptyMessage: '.js-category-reductions-empty',
    breadcrumb: '.js-category-reduction-breadcrumb',
    categoryIdInput: '.js-category-reduction-category-id',
    reductionInput: 'input[name$="[reduction]"]',
    addButton: '.js-add-category-reduction',
    removeButton: '.js-remove-category-reduction',
  },
  categoryReductionPicker: {
    container: '.js-category-reduction-picker-container',
    picker: '.js-category-reduction-picker',
    tree: '#customer_group_category_reduction_picker_category',
    checkedCategory: '#customer_group_category_reduction_picker_category input[type="radio"]:checked',
    reductionInput: '#customer_group_category_reduction_picker_reduction',
    error: '.js-category-reduction-picker-error',
    confirmButton: '.js-confirm-category-reduction',
  },
};

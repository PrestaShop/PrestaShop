/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

$(() => {
  const customerB2bGrid = new window.prestashop.component.Grid('customer_b2b');

  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.ReloadListExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.ExportToSqlManagerExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.FiltersResetExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.SortingExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.BulkActionCheckboxExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.SubmitBulkActionExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.SubmitGridActionExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.FiltersSubmitButtonEnablerExtension());
  customerB2bGrid.addExtension(new window.prestashop.component.GridExtensions.AsyncToggleColumnExtension());
});

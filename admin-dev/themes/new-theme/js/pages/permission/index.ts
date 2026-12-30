/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

$(() => {
  const permissionGrid = new window.prestashop.component.Grid('profile_permission');

  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.ReloadListExtension());
  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.ExportToSqlManagerExtension());
  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.FiltersResetExtension());
  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.SortingExtension());
  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.LinkRowActionExtension());
  permissionGrid.addExtension(new window.prestashop.component.GridExtensions.FiltersSubmitButtonEnablerExtension());
});

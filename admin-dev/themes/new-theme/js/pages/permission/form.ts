/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import PermissionMap from '@pages/permission/permission-map';
import PermissionTable from '@pages/permission/permission-table';

const {$} = window;

$(() => {
  document.querySelectorAll<HTMLElement>(PermissionMap.table).forEach((table) => new PermissionTable(table));
});

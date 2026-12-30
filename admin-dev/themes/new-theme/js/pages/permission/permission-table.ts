/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import PermissionMap from '@pages/permission/permission-map';

/**
 * Table of permission checkboxes. The columns come from the markup, the component does not know the permissions,
 * except "read" which decides if a page is displayed in the menu.
 * Only the changed rows are written in the hidden input, as JSON.
 */
export default class PermissionTable {
  private readonly container: HTMLElement;

  private readonly input: HTMLInputElement;

  private readonly rows: HTMLElement[];

  private readonly rowsById: Map<string, HTMLElement>;

  constructor(container: HTMLElement) {
    this.container = container;
    this.input = container.querySelector<HTMLInputElement>(PermissionMap.input)!;
    this.rows = Array.from(container.querySelectorAll<HTMLElement>(PermissionMap.row));
    this.rowsById = new Map(this.rows.map((row) => [row.dataset.rowId!, row]));

    container.addEventListener('change', (event) => this.onChange(event.target as HTMLInputElement));
    this.refresh();
  }

  private onChange(target: HTMLInputElement): void {
    if (this.isToggleAll(target)) {
      const checkboxes = this.getToggledCheckboxes(target).filter((checkbox) => !checkbox.disabled);
      // Not based on the state of the "All" checkbox: it stays half-checked when some permissions cannot be edited
      const checked = !checkboxes.every((checkbox) => checkbox.checked);
      checkboxes.forEach((checkbox) => Object.assign(checkbox, {checked}));
    }

    this.refresh();
  }

  private isToggleAll(target: HTMLInputElement): boolean {
    return target.matches([PermissionMap.rowAll, PermissionMap.columnAll, PermissionMap.tableAll].join(','));
  }

  private getToggledCheckboxes(toggleAll: HTMLInputElement): HTMLInputElement[] {
    if (toggleAll.matches(PermissionMap.rowAll)) {
      return this.getCheckboxes(toggleAll.closest<HTMLElement>(PermissionMap.row)!);
    }

    if (toggleAll.matches(PermissionMap.columnAll)) {
      return this.getCheckboxes(this.container, `[data-permission="${toggleAll.dataset.permission}"]`);
    }

    return this.getCheckboxes(this.container);
  }

  private getCheckboxes(parent: HTMLElement, filter = ''): HTMLInputElement[] {
    return Array.from(parent.querySelectorAll<HTMLInputElement>(`${PermissionMap.checkbox}${filter}`));
  }

  private refresh(): void {
    this.container
      .querySelectorAll<HTMLInputElement>([PermissionMap.rowAll, PermissionMap.columnAll, PermissionMap.tableAll].join(','))
      .forEach((toggleAll) => this.refreshToggleAll(toggleAll));
    this.rows.forEach((row) => this.refreshHiddenHint(row));
    this.input.value = JSON.stringify(this.getChangedRows());
  }

  private refreshToggleAll(toggleAll: HTMLInputElement): void {
    const checkboxes = this.getToggledCheckboxes(toggleAll);
    const checkedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
    const isIndeterminate = checkedCount > 0 && checkedCount < checkboxes.length;

    Object.assign(toggleAll, {
      checked: checkedCount === checkboxes.length,
      indeterminate: isIndeterminate,
      disabled: checkboxes.every((checkbox) => checkbox.disabled),
    });
    toggleAll.classList.toggle('indeterminate', isIndeterminate);
  }

  private refreshHiddenHint(row: HTMLElement): void {
    let isHidden = false;

    if (this.isReadable(row)) {
      let parent = this.rowsById.get(row.dataset.parentId ?? '');

      while (parent && !isHidden) {
        isHidden = !this.isReadable(parent);
        parent = this.rowsById.get(parent.dataset.parentId ?? '');
      }
    }

    row.querySelector(PermissionMap.hiddenHint)?.classList.toggle('d-none', !isHidden);
  }

  private isReadable(row: HTMLElement): boolean {
    return this.getCheckboxes(row, '[data-permission="read"]').some((checkbox) => checkbox.checked);
  }

  private getChangedRows(): Record<string, number | boolean>[] {
    return this.rows
      .map((row) => ({row, checkboxes: this.getCheckboxes(row)}))
      .filter(({checkboxes}) => checkboxes.some((checkbox) => checkbox.checked !== (checkbox.dataset.initial === '1')))
      .map(({row, checkboxes}) => {
        const changedRow: Record<string, number | boolean> = {
          [this.container.dataset.rowIdName!]: Number(row.dataset.rowId),
        };
        checkboxes.forEach((checkbox) => {
          changedRow[checkbox.dataset.permission!] = checkbox.checked;
        });

        return changedRow;
      });
  }
}

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import {Modal} from '@components/modal';
import Router from '@components/router';
import CustomerGroupFormMap from '@pages/customer-groups/form/customer-group-form-map';

const {categoryReductions: CollectionMap, categoryReductionPicker: PickerMap} = CustomerGroupFormMap;

type BreadcrumbPart = {
  id: string,
  name: string,
};

/**
 * Adds and removes the category reduction rows of the CollectionType, the new row being picked in a modal
 * (category tree + percentage) built from the unmapped picker fields of the form.
 */
export default class CategoryReductionsManager {
  private readonly container: HTMLElement;

  private readonly pickerContainer: HTMLElement;

  private readonly picker: HTMLElement;

  private readonly router: Router;

  private rowIndex: number;

  private modal: Modal | null = null;

  constructor() {
    this.container = <HTMLElement>document.querySelector(CollectionMap.container);
    this.pickerContainer = <HTMLElement>document.querySelector(PickerMap.container);
    this.picker = <HTMLElement>document.querySelector(PickerMap.picker);
    this.router = new Router();
    this.rowIndex = parseInt(this.container.dataset.rowIndex ?? '0', 10) || 0;

    this.container.querySelector(CollectionMap.addButton)?.addEventListener('click', () => this.openPicker());
    this.container.addEventListener('click', (event: Event) => {
      const removeButton = (<HTMLElement>event.target).closest(CollectionMap.removeButton);

      if (removeButton) {
        removeButton.closest(CollectionMap.row)?.remove();
        this.toggleEmptyState();
      }
    });
    this.picker.querySelector(PickerMap.confirmButton)?.addEventListener('click', () => this.confirmPicker());
  }

  private openPicker(): void {
    this.resetPicker();

    this.modal = new Modal({
      id: 'category-reduction-modal',
      modalTitle: this.container.dataset.modalTitle,
      closable: true,
      // The modal is removed from the DOM once closed, the picker goes back to the form for the next opening, emptied
      // since its inputs are submitted with the form
      closeCallback: () => {
        this.resetPicker();
        this.pickerContainer.appendChild(this.picker);
      },
    });
    this.modal.modal.message.appendChild(this.picker);
    this.modal.show();
  }

  private confirmPicker(): void {
    const checkedCategory = document.querySelector<HTMLInputElement>(PickerMap.checkedCategory);
    const reductionInput = <HTMLInputElement>document.querySelector(PickerMap.reductionInput);
    const reduction = reductionInput.value.trim().replace(',', '.');

    if (!checkedCategory) {
      this.showPickerError(this.container.dataset.missingCategoryError);

      return;
    }

    const reductionValue = Number(reduction);

    if (reduction === '' || Number.isNaN(reductionValue) || reductionValue < 0 || reductionValue > 100) {
      this.showPickerError(this.container.dataset.invalidReductionError);

      return;
    }

    if (this.hasCategory(checkedCategory.value)) {
      this.showPickerError(this.container.dataset.duplicateCategoryError);

      return;
    }

    this.addRow(this.getBreadcrumb(checkedCategory), reduction);
    this.modal?.hide();
  }

  private addRow(breadcrumb: BreadcrumbPart[], reduction: string): void {
    const prototypeName = this.container.dataset.prototypeName ?? '__name__';
    const template = document.createElement('template');
    template.innerHTML = (this.container.dataset.prototype ?? '')
      .split(prototypeName)
      .join(String(this.rowIndex))
      .trim();
    this.rowIndex += 1;

    const row = <HTMLElement>template.content.firstElementChild;
    const categoryId = breadcrumb[breadcrumb.length - 1].id;
    (<HTMLInputElement>row.querySelector(CollectionMap.categoryIdInput)).value = categoryId;
    (<HTMLInputElement>row.querySelector(CollectionMap.reductionInput)).value = reduction;
    this.renderBreadcrumb(<HTMLElement>row.querySelector(CollectionMap.breadcrumb), breadcrumb);

    this.container.querySelector(CollectionMap.rows)?.appendChild(row);
    this.toggleEmptyState();
  }

  private renderBreadcrumb(element: HTMLElement, breadcrumb: BreadcrumbPart[]): void {
    breadcrumb.forEach((part: BreadcrumbPart, index: number) => {
      if (index > 0) {
        element.append(' > ');
      }
      const link = document.createElement('a');
      link.href = this.router.generate('admin_categories_edit', {categoryId: part.id});
      link.target = '_blank';
      link.textContent = part.name;
      element.append(link);
    });
  }

  /**
   * The breadcrumb is read from the tree: the checked input and the inputs of its ancestor items.
   */
  private getBreadcrumb(checkedCategory: HTMLInputElement): BreadcrumbPart[] {
    const breadcrumb: BreadcrumbPart[] = [];
    let item = checkedCategory.closest('li');

    while (item) {
      const input = item.querySelector<HTMLInputElement>(':scope > .js-input-wrapper input');

      if (input) {
        breadcrumb.unshift({id: input.value, name: input.closest('label')?.textContent?.trim() ?? input.value});
      }
      item = item.parentElement?.closest('li') ?? null;
    }

    return breadcrumb;
  }

  private hasCategory(categoryId: string): boolean {
    return Array.from(this.container.querySelectorAll<HTMLInputElement>(CollectionMap.categoryIdInput))
      .some((input: HTMLInputElement) => input.value === categoryId);
  }

  private showPickerError(message: string | undefined): void {
    const error = <HTMLElement> this.picker.querySelector(PickerMap.error);
    (<HTMLElement>error.querySelector('.alert-text')).textContent = message ?? '';
    error.classList.remove('d-none');
  }

  private resetPicker(): void {
    this.picker.querySelector(PickerMap.error)?.classList.add('d-none');
    this.picker.querySelectorAll<HTMLInputElement>('input[type="radio"]').forEach((input: HTMLInputElement) => {
      // eslint-disable-next-line no-param-reassign
      input.checked = false;
    });
    (<HTMLInputElement> this.picker.querySelector(PickerMap.reductionInput)).value = '';
  }

  private toggleEmptyState(): void {
    const isEmpty = this.container.querySelectorAll(CollectionMap.row).length === 0;
    this.container.querySelector(CollectionMap.table)?.classList.toggle('d-none', isEmpty);
    this.container.querySelector(CollectionMap.emptyMessage)?.classList.toggle('d-none', !isEmpty);
  }
}

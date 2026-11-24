/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import BusinessEntityFormMap from '@pages/business-entity/form/business-entity-form-map';

export interface BusinessEntityIdentifier {
  businessIdentifierId: string;
  value: string;
}

export default class BusinessEntityIdentifierCollection {
  private readonly map: { [key: string]: string } = BusinessEntityFormMap;

  private readonly container: HTMLElement;

  private readonly selector: HTMLSelectElement;

  private readonly addButton: HTMLButtonElement;

  private readonly labelsByTypeId: Map<string, string> = new Map();

  constructor() {
    const container = document.querySelector<HTMLElement>(this.map.businessEntityIdentifiers);
    const selector = document.querySelector<HTMLSelectElement>(this.map.businessEntityIdentifierSelector);
    const addButton = document.querySelector<HTMLButtonElement>(this.map.addBusinessEntityIdentifier);

    if (container === null || selector === null || addButton === null) {
      throw new Error('BusinessEntityIdentifierCollection: container, selector or add button not found');
    }

    this.container = container;
    this.selector = selector;
    this.addButton = addButton;

    this.collectLabels();
    this.addButton.addEventListener('click', () => this.addRowFromSelector());

    this.rows().forEach((row) => this.setUpRow(row));
    this.refreshAddButton();
  }

  getIdentifiers(): BusinessEntityIdentifier[] {
    return this.rows()
      .map((row) => ({
        businessIdentifierId: this.getRowTypeId(row),
        value: (row.querySelector<HTMLInputElement>(this.map.businessEntityIdentifierValue)?.value ?? '').trim(),
      }))
      .filter((identifier) => identifier.businessIdentifierId !== '' && identifier.value !== '');
  }

  private rows(): HTMLElement[] {
    return Array.from(this.container.querySelectorAll<HTMLElement>(this.map.businessEntityIdentifierRow));
  }

  private collectLabels(): void {
    this.selector.querySelectorAll<HTMLOptionElement>('option').forEach((option) => {
      if (option.value !== '') {
        this.labelsByTypeId.set(option.value, option.textContent ?? '');
      }
    });
  }

  private addRowFromSelector(): void {
    const typeId = this.selector.value;

    if (typeId === '') {
      this.selector.focus();

      return;
    }

    const index = Number(this.container.dataset.index ?? '0');
    const template = document.createElement('template');
    template.innerHTML = (this.container.dataset.prototype ?? '').replace(/__name__/g, String(index)).trim();

    const row = <HTMLElement | null>template.content.firstElementChild;

    if (row === null) {
      return;
    }

    const typeInput = row.querySelector<HTMLInputElement>(this.map.businessEntityIdentifierTypeInput);

    if (typeInput) {
      typeInput.value = typeId;
    }

    this.container.appendChild(row);
    this.container.dataset.index = String(index + 1);

    this.setUpRow(row);
    this.selector.value = '';
    this.refreshAddButton();

    row.querySelector<HTMLInputElement>(this.map.businessEntityIdentifierValue)?.focus();
  }

  private setUpRow(row: HTMLElement): void {
    const typeId = this.getRowTypeId(row);
    const label = row.querySelector<HTMLElement>(this.map.businessEntityIdentifierLabel);

    if (label) {
      label.textContent = this.labelsByTypeId.get(typeId) ?? label.textContent;
    }

    this.toggleSelectorOption(typeId, true);

    row.querySelector<HTMLElement>(this.map.deleteBusinessEntityIdentifier)?.addEventListener('click', () => {
      this.toggleSelectorOption(typeId, false);
      row.remove();
      this.refreshAddButton();
      this.selector.focus();
    });
  }

  private toggleSelectorOption(typeId: string, disabled: boolean): void {
    if (typeId === '') {
      return;
    }

    const option = this.selector.querySelector<HTMLOptionElement>(`option[value="${typeId}"]`);

    if (option) {
      option.disabled = disabled;
    }
  }

  private refreshAddButton(): void {
    this.addButton.disabled = !Array.from(this.selector.options)
      .some((option) => option.value !== '' && !option.disabled);
  }

  private getRowTypeId(row: HTMLElement): string {
    return row.querySelector<HTMLInputElement>(this.map.businessEntityIdentifierTypeInput)?.value ?? '';
  }
}

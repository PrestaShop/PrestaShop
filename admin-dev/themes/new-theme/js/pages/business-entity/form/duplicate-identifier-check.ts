/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import BusinessEntityFormMap from '@pages/business-entity/form/business-entity-form-map';
import BusinessEntityIdentifierCollection, {
  BusinessEntityIdentifier,
} from '@pages/business-entity/form/business-entity-identifier-collection';
import {ConfirmModal} from '@components/modal';
import {escape} from 'lodash';

interface Duplicate {
  label: string;
  value: string;
  businessEntityName: string;
}

interface DuplicateResponse {
  duplicates: Duplicate[];
}

export default class DuplicateIdentifierCheck {
  private readonly map: { [key: string]: string } = BusinessEntityFormMap;

  private readonly identifierCollection: BusinessEntityIdentifierCollection;

  private readonly container!: HTMLElement;

  private readonly form!: HTMLFormElement;

  private readonly url!: string;

  private readonly businessEntityId!: string;

  private pending = false;

  constructor(identifierCollection: BusinessEntityIdentifierCollection) {
    this.identifierCollection = identifierCollection;

    const container = document.querySelector<HTMLElement>(this.map.businessEntityIdentifiers);
    const form = container?.closest('form') ?? null;

    if (container === null || form === null) {
      return;
    }

    this.container = container;
    this.form = form;
    this.url = container.dataset.checkDuplicateUrl ?? '';
    this.businessEntityId = form.dataset.businessEntityId ?? '';

    this.form.addEventListener('submit', (event: Event) => this.handleSubmit(event));
  }

  private handleSubmit(event: Event): void {
    if (this.pending) {
      event.preventDefault();

      return;
    }

    if (this.url === '') {
      return;
    }

    const identifiers = this.identifierCollection.getIdentifiers();
    const countryId = this.getBillingCountryId();

    if (identifiers.length === 0 || (countryId === '' && this.businessEntityId === '')) {
      return;
    }

    event.preventDefault();
    this.pending = true;

    fetch(this.url, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
      body: DuplicateIdentifierCheck.buildRequestBody(identifiers, countryId, this.businessEntityId),
    })
      .then((response: Response) => {
        if (!response.ok) {
          throw new Error(`Duplicate check answered ${response.status}`);
        }

        return response.json();
      })
      .then((result: DuplicateResponse) => {
        if (result.duplicates.length === 0) {
          this.form.submit();

          return;
        }

        this.askForConfirmation(result.duplicates);
      })
      .catch((error: unknown) => {
        console.error('Could not check the business IDs for duplicates', error);
        this.form.submit();
      });
  }

  private askForConfirmation(duplicates: Duplicate[]): void {
    const modal = new ConfirmModal(
      {
        id: 'business-entity-duplicate-identifier-modal',
        confirmTitle: this.container.dataset.modalTitle ?? '',
        confirmMessage: DuplicateIdentifierCheck.buildMessage(
          this.container.dataset.modalLine ?? '',
          duplicates,
        ),
        confirmButtonLabel: this.container.dataset.modalApply ?? '',
        closeButtonLabel: this.container.dataset.modalCancel ?? '',
        confirmButtonClass: 'btn-primary',
        closable: true,
      },
      () => this.form.submit(),
    );

    this.pending = false;
    modal.show();
  }

  private getBillingCountryId(): string {
    const defaultIndex = document
      .querySelector<HTMLInputElement>(this.map.businessEntityDefaultBillingAddress)?.value ?? '';

    const defaultCard = Array.from(document.querySelectorAll<HTMLElement>(
      `${this.map.businessEntityBillingAddress} ${this.map.businessEntityAddressId}`,
    )).find((card) => card.dataset.addressIndex === defaultIndex);

    const firstCountrySelect = document.querySelector<HTMLSelectElement>(
      `${this.map.businessEntityBillingAddress} ${this.map.businessEntityAddressCountrySelect}`,
    );
    const countrySelect = defaultCard?.querySelector<HTMLSelectElement>(this.map.businessEntityAddressCountrySelect)
      ?? firstCountrySelect;

    return countrySelect?.value ?? '';
  }

  private static buildRequestBody(
    identifiers: BusinessEntityIdentifier[],
    countryId: string,
    businessEntityId: string,
  ): string {
    const params = new URLSearchParams();

    if (countryId !== '') {
      params.set('countryId', countryId);
    }

    if (businessEntityId !== '') {
      params.set('businessEntityId', businessEntityId);
    }

    identifiers.forEach((identifier, index) => {
      params.set(`identifiers[${index}][businessIdentifierId]`, identifier.businessIdentifierId);
      params.set(`identifiers[${index}][value]`, identifier.value);
    });

    return params.toString();
  }

  private static buildMessage(linePattern: string, duplicates: Duplicate[]): string {
    const items = duplicates
      .map((duplicate) => {
        const line = linePattern
          .replace('%identifier%', () => duplicate.label)
          .replace('%value%', () => duplicate.value)
          .replace('%business_entity%', () => duplicate.businessEntityName);

        return `<li>${escape(line)}</li>`;
      })
      .join('');

    return `<ul>${items}</ul>`;
  }
}

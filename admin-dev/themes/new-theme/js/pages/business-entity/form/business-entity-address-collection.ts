/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
import BusinessEntityFormMap from '@pages/business-entity/form/business-entity-form-map';
import CountryDniRequiredToggler from '@components/country-dni-required-toggler';
import CountryPostcodeRequiredToggler from '@components/country-postcode-required-toggler';
import CountryStateSelectionToggler from '@components/country-state-selection-toggler';

// @TODO: typescript-eslint adds a no-shadow there, remove it when it's fixed on their side
// eslint-disable-next-line no-shadow
enum AddressTypeEnum {
  BILLING = 'billing',
  SHIPPING = 'shipping',
}

type AddressCard = HTMLElement & {
  dataset: DOMStringMap & {
    addressIndex: string;
  };
};

export default class BusinessEntityAddressCollection {
  private selectedShippingAddress: AddressCard | null = null;

  private selectedBillingAddress: AddressCard | null = null;

  private readonly map: { [key: string]: string } = BusinessEntityFormMap;

  private readonly billingCollection: HTMLElement;

  private readonly shippingCollection: HTMLElement;

  private readonly defaultBillingInput: HTMLInputElement;

  private readonly defaultShippingInput: HTMLInputElement;

  constructor() {
    const billingCollection = document.querySelector<HTMLElement>(this.map.businessEntityBillingAddressCollection);
    const shippingCollection = document.querySelector<HTMLElement>(this.map.businessEntityShippingAddressCollection);
    const defaultBillingInput = document.querySelector<HTMLInputElement>(this.map.businessEntityDefaultBillingAddress);
    const defaultShippingInput = document.querySelector<HTMLInputElement>(this.map.businessEntityDefaultShippingAddress);

    if (billingCollection === null || shippingCollection === null) {
      throw new Error('BusinessEntityAddressCollection: billing or shipping addresses not found');
    }

    if (defaultBillingInput === null || defaultShippingInput === null) {
      throw new Error('BusinessEntityAddressCollection: default address input not found');
    }

    this.billingCollection = billingCollection;
    this.shippingCollection = shippingCollection;
    this.defaultBillingInput = defaultBillingInput;
    this.defaultShippingInput = defaultShippingInput;

    this.attachEventListeners();
    this.initAddresses(AddressTypeEnum.BILLING);
    this.initAddresses(AddressTypeEnum.SHIPPING);
    this.initShippingVisibilityToggle();
  }

  private attachEventListeners(): void {
    document.addEventListener('click', this.handleClick);
  }

  private initShippingVisibilityToggle(): void {
    const toggles = document.querySelectorAll<HTMLInputElement>(
      this.map.businessEntityBillingAddressAsShippingToggle,
    );

    if (toggles.length === 0) {
      throw new Error('BusinessEntityAddressCollection: shipping address switch not found');
    }

    toggles.forEach((toggle) => toggle.addEventListener('change', () => this.updateShippingFormVisibility()));
    this.updateShippingFormVisibility();
  }

  private updateShippingFormVisibility(): void {
    const checked = document.querySelector<HTMLInputElement>(
      `${this.map.businessEntityBillingAddressAsShippingToggle}:checked`,
    );

    const useBillingAsShipping = checked?.value === '1';
    const elements = document.querySelectorAll<HTMLElement>(this.map.businessEntityShippingForm);

    for (let index = 0; index < elements.length; index += 1) {
      elements[index].classList.toggle('d-none', useBillingAsShipping);
    }

    document.querySelectorAll<HTMLFieldSetElement>(this.map.businessEntityNewShippingAddressFields)
      .forEach((fields) => fields.toggleAttribute('disabled', useBillingAsShipping));
  }

  private handleClick = (event: Event): void => {
    const target = event.target as HTMLElement;

    const addBtn = target.closest<HTMLElement>(
      `${this.map.addBusinessEntityBillingAddress}, ${this.map.addBusinessEntityShippingAddress}`,
    );

    if (addBtn) {
      const addressType = addBtn.matches(this.map.addBusinessEntityBillingAddress)
        ? AddressTypeEnum.BILLING
        : AddressTypeEnum.SHIPPING;
      this.addFormToCollection(addressType);
      return;
    }

    const deleteBtn = target.closest<HTMLElement>(this.map.deleteBusinessEntityAddress);

    if (deleteBtn) {
      this.removeAddress(deleteBtn);
      return;
    }

    const setAsDefaultBtn = target.closest<HTMLElement>(this.map.setAsDefaultBusinessEntityAddress);

    if (setAsDefaultBtn) {
      this.setAsDefaultAddress(setAsDefaultBtn);
    }
  };

  private initAddresses(addressType: AddressTypeEnum): void {
    const isBilling = addressType === AddressTypeEnum.BILLING;
    const itemSelector = isBilling ? this.map.businessEntityBillingAddress : this.map.businessEntityShippingAddress;
    const defaultInput = isBilling ? this.defaultBillingInput : this.defaultShippingInput;
    const addressCards: AddressCard[] = [];

    document.querySelectorAll<HTMLElement>(itemSelector).forEach((item) => {
      const addressCard = item.querySelector<AddressCard>(this.map.businessEntityAddressId);

      if (addressCard === null || item.matches(this.map.businessEntityMirroredAddress)) {
        return;
      }

      this.addRequiredToggler(addressCard);
      this.toggleDefault(addressCard, false);
      addressCards.push(addressCard);
    });

    const defaultCard = addressCards.find((card) => card.dataset.addressIndex === defaultInput.value) ?? addressCards[0];

    if (defaultCard) {
      this.setDefaultAddress(defaultCard, addressType);
    }
  }

  private addRequiredToggler(addressCard: AddressCard): void {
    if (addressCard.querySelector(this.map.businessEntityAddressCountrySelect) === null) {
      return;
    }

    const cardSelector = this.getAddressCardSelector(addressCard);
    const countrySelector = cardSelector + this.map.businessEntityAddressCountrySelect;

    new CountryDniRequiredToggler(
      countrySelector,
      cardSelector + this.map.businessEntityAddressDniInput,
      cardSelector + this.map.businessEntityAddressDniLabel,
    );
    new CountryPostcodeRequiredToggler(
      countrySelector,
      cardSelector + this.map.businessEntityAddressPostcodeSelect,
      cardSelector + this.map.businessEntityAddressPostcodeLabel,
    );
    new CountryStateSelectionToggler(
      countrySelector,
      cardSelector + this.map.businessEntityAddressStateSelect,
      cardSelector + this.map.businessEntityAddressStateBlock,
    );
  }

  private addFormToCollection(addressType: AddressTypeEnum): void {
    const collectionHolder = addressType === AddressTypeEnum.BILLING ? this.billingCollection : this.shippingCollection;
    const index = collectionHolder.dataset.index ?? '0';
    const template = document.createElement('template');
    template.innerHTML = (collectionHolder.dataset.prototype ?? '').replace(/__name__/g, index).trim();

    const addressCard = <AddressCard | null>template.content.firstElementChild;

    if (addressCard === null || !addressCard.matches(this.map.businessEntityAddressId)) {
      throw new Error('BusinessEntityAddressCollection: address prototype not found');
    }

    const item = document.createElement('li');
    item.appendChild(addressCard);

    if (addressType === AddressTypeEnum.BILLING && !this.selectedBillingAddress) {
      this.setDefaultAddress(addressCard, AddressTypeEnum.BILLING);
    } else if (addressType === AddressTypeEnum.SHIPPING && !this.selectedShippingAddress) {
      this.setDefaultAddress(addressCard, AddressTypeEnum.SHIPPING);
    }

    collectionHolder.insertBefore(item, collectionHolder.querySelector(this.map.businessEntityMirroredAddress));

    this.addRequiredToggler(addressCard);

    collectionHolder.dataset.index = String(Number(index) + 1);

    this.renumberAddresses(collectionHolder);

    addressCard.querySelector<HTMLInputElement>(this.map.businessEntityAddressAliasInput)?.focus();
  }

  private renumberAddresses(collectionHolder: HTMLElement): void {
    const template = collectionHolder.dataset.addressLabelTemplate ?? '';
    const labels = collectionHolder
      .querySelectorAll<HTMLElement>(`li:not(.d-none) ${this.map.businessEntityAddressPosition}`);

    for (let index = 0; index < labels.length; index += 1) {
      labels[index].textContent = template.replace('%position%', String(index + 1));
    }
  }

  private removeAddress(deleteBtn: HTMLElement): void {
    const item = deleteBtn.closest('li');

    if (!item) {
      return;
    }

    const addressCard = item.querySelector(this.map.businessEntityAddressId);
    const isDefaultBilling = addressCard !== null && addressCard === this.selectedBillingAddress;
    const isDefaultShipping = addressCard !== null && addressCard === this.selectedShippingAddress;

    if (isDefaultBilling || isDefaultShipping) {
      if (!this.canRemoveDefaultAddress(item)) {
        window.showErrorMessage(item.parentElement?.dataset.defaultAddressRemovalError ?? '');
        return;
      }

      if (isDefaultBilling) {
        this.selectedBillingAddress = null;
      } else {
        this.selectedShippingAddress = null;
      }
    }

    const addButtonSelector = item.matches(this.map.businessEntityBillingAddress)
      ? this.map.addBusinessEntityBillingAddress
      : this.map.addBusinessEntityShippingAddress;
    const linkedAddressId = this.getLinkedAddressId(item);
    const twins = linkedAddressId !== null ? this.findTwins(item, linkedAddressId) : [];
    [item, ...twins].forEach((removedItem) => this.removeItem(removedItem));

    this.updateMirroredAddresses();

    document.querySelector<HTMLElement>(addButtonSelector)?.focus();
  }

  private canRemoveDefaultAddress(item: HTMLElement): boolean {
    const ownItems = Array.from(item.parentElement?.children ?? [])
      .filter((sibling) => !sibling.matches(this.map.businessEntityMirroredAddress));

    return ownItems.length === 1 && item.querySelector(this.map.businessEntityStoredDefaultAddress) === null;
  }

  private getLinkedAddressId(item: HTMLElement): string | null {
    if (item.matches(this.map.businessEntityMirroredAddress)) {
      return item.dataset.addressId ?? null;
    }

    const addressIdInput = item.querySelector<HTMLInputElement>(this.map.businessEntityLinkedAddressIdInput);

    return addressIdInput?.value || null;
  }

  private findTwins(item: HTMLElement, addressId: string): HTMLElement[] {
    const isMirrored = item.matches(this.map.businessEntityMirroredAddress);

    if (!isMirrored && !item.matches(this.map.businessEntityBillingAddress)) {
      return [];
    }

    const twinSelector = isMirrored ? this.map.businessEntityBillingAddress : this.map.businessEntityMirroredAddress;

    return Array.from(document.querySelectorAll<HTMLElement>(twinSelector))
      .filter((twin) => this.getLinkedAddressId(twin) === addressId);
  }

  private updateMirroredAddresses(): void {
    const defaultBillingItem = this.selectedBillingAddress?.closest('li') ?? null;
    const defaultBillingAddressId = defaultBillingItem ? this.getLinkedAddressId(defaultBillingItem) : null;

    document.querySelectorAll<HTMLElement>(this.map.businessEntityMirroredAddress).forEach((mirroredItem) => {
      mirroredItem.classList.toggle('d-none', mirroredItem.dataset.addressId === defaultBillingAddressId);
    });

    this.renumberAddresses(this.shippingCollection);
  }

  private removeItem(item: HTMLElement): void {
    const collectionHolder = item.parentElement;

    item.remove();

    if (collectionHolder) {
      this.renumberAddresses(collectionHolder);
    }
  }

  private setAsDefaultAddress(setAsDefaultBtn: HTMLElement): void {
    const addressCard = setAsDefaultBtn.closest(this.map.businessEntityAddressId) as AddressCard;

    if (!addressCard) {
      return;
    }

    const addressType = setAsDefaultBtn.closest(this.map.businessEntityBillingAddressCollection)
      ? AddressTypeEnum.BILLING
      : AddressTypeEnum.SHIPPING;

    this.setDefaultAddress(addressCard, addressType);
  }

  private toggleDefault(addressCard: AddressCard, isDefault: boolean): void {
    addressCard.classList.toggle('bg-light', isDefault);
    addressCard.querySelector(this.map.businessEntityAddressCardHeader)?.classList.toggle('bg-light', isDefault);
    addressCard.querySelector(this.map.businessEntityDefaultAddressBadge)?.classList.toggle('d-none', !isDefault);
    addressCard.querySelector(this.map.setAsDefaultBusinessEntityAddress)?.classList.toggle('d-none', isDefault);
  }

  private setDefaultAddress(addressCard: AddressCard, addressType: AddressTypeEnum): void {
    const isBilling = addressType === AddressTypeEnum.BILLING;
    const previousDefaultCard = isBilling ? this.selectedBillingAddress : this.selectedShippingAddress;

    if (previousDefaultCard) {
      this.toggleDefault(previousDefaultCard, false);
    }

    this.toggleDefault(addressCard, true);

    if (isBilling) {
      this.selectedBillingAddress = addressCard;
      this.defaultBillingInput.value = addressCard.dataset.addressIndex;
      this.updateMirroredAddresses();
    } else {
      this.selectedShippingAddress = addressCard;
      this.defaultShippingInput.value = addressCard.dataset.addressIndex;
    }
  }

  private getAddressCardSelector(item: AddressCard): string {
    const collectionSelector = item.closest(this.map.businessEntityBillingAddressCollection)
      ? this.map.businessEntityBillingAddressCollection
      : this.map.businessEntityShippingAddressCollection;

    return `${collectionSelector} [data-address-index="${item.dataset.addressIndex}"] `;
  }
}

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import ProductMap from '@pages/product/product-map';
import EventEmitter from '@components/event-emitter';
import Router from '@components/router';
import ConfirmModal from '@components/modal';
import ProductEventMap from '@pages/product/product-event-map';
import {isUndefined} from '@components/typeguard';

const {$} = window;

interface FeatureValue {
  id: number,
  value: string,
}

// Custom value of a row when it was switched to a predefined value, restored when the merchant picks
// the custom value option again before saving
interface StoredCustomValue {
  featureValueId: string,
  featureValueName: string,
  customValues: string[],
}

/**
 * Set of CSS selectors used by the widget. Both the product (`ProductMap.featureValues`) and the
 * combination (`ProductMap.combinationFeatureValues`) maps implement this shape, which is what
 * allows the very same manager to drive both widgets.
 */
export interface FeatureValuesMap {
  controlsContainer: string,
  collectionContainer: string,
  collectionRowsContainer: string,
  featureSelect: string,
  featureValueSelect: string,
  newCustomValuesContainers: string,
  newCustomValueInputs: string,
  featureRow: string,
  featureRowByFeatureId: (featureId: string) => string,
  featureValueRow: string,
  featureIdInput: string,
  featureNameInput: string,
  featureNameCell: string,
  featureValueRowByFeatureId: (featureId: string) => string,
  featureValueIdInput: string,
  featureValueNameInput: string,
  featureValueNamePreview: string,
  featureValuePreview: string,
  isCustomInput: string,
  customValuesContainer: string,
  customValueByLangId: (langId: number) => string,
  deleteFeatureValue: string,
  editFeatureValue: string,
  addFeatureValue: string,
  featureValueLoader: string,
}

export interface FeatureValuesManagerOptions {
  // Selector map to use, defaults to the product one
  map?: FeatureValuesMap,
  // Root container the widget is scoped to. When null (default) selectors are resolved globally
  // (product page); when provided the widget is scoped to it (combination form in a modal).
  container?: JQuery | null,
  // Id of the deletion confirmation modal, must be unique per widget instance on the page
  deleteModalId?: string,
  // Optional hook called whenever a value is added or removed, used by the combination form to flag
  // itself as updated (its hidden inputs/DOM rows do not trigger the modal's input listeners).
  onChange?: (() => void) | null,
}

export default class FeatureValuesManager {
  router: Router;

  eventEmitter: typeof EventEmitter;

  map: FeatureValuesMap;

  $container: JQuery | null;

  deleteModalId: string;

  onChange: (() => void) | null;

  $controlsContainer: JQuery;

  $featureSelector: JQuery;

  $featureValueSelector: JQuery;

  $newCustomValuesContainers: JQuery;

  $newCustomValueInputs: JQuery;

  $featureValueLoader: JQuery;

  $addFeatureValueButton: JQuery;

  $collectionContainer: JQuery;

  $collectionRowsContainer: JQuery;

  featureValues: Array<FeatureValue[]> = [];

  /**
   * @param eventEmitter {EventEmitter}
   * @param options {FeatureValuesManagerOptions}
   */
  constructor(eventEmitter: typeof EventEmitter, options: FeatureValuesManagerOptions = {}) {
    this.router = new Router();
    this.eventEmitter = eventEmitter;
    this.map = options.map ?? ProductMap.featureValues;
    this.$container = options.container ?? null;
    this.deleteModalId = options.deleteModalId ?? 'modal-confirm-delete-feature-value';
    this.onChange = options.onChange ?? null;

    this.$controlsContainer = this.find(this.map.controlsContainer);
    this.$featureSelector = $(this.map.featureSelect, this.$controlsContainer);
    this.$featureValueSelector = $(this.map.featureValueSelect, this.$controlsContainer);
    this.$newCustomValuesContainers = $(this.map.newCustomValuesContainers, this.$controlsContainer);
    this.$newCustomValueInputs = $(this.map.newCustomValueInputs, this.$newCustomValuesContainers);
    this.$addFeatureValueButton = $(this.map.addFeatureValue, this.$controlsContainer);
    this.$featureValueLoader = $(this.map.featureValueLoader, this.$controlsContainer);
    this.$collectionContainer = this.find(this.map.collectionContainer);
    this.$collectionRowsContainer = this.find(this.map.collectionRowsContainer);

    // Nothing to manage if the features widget is not present (e.g. feature disabled)
    if (!this.$controlsContainer.length) {
      return;
    }

    this.$featureSelector.select2();
    this.$featureValueSelector.select2();

    this.watchFeatureSelectors();
    this.watchDeleteButtons();
    this.watchEditButtons();
    this.watchAddButton();

    // Init select2
    $('select[data-toggle="select2"]', this.$collectionRowsContainer).select2();
  }

  /**
   * Resolve a selector, scoped to the container when one was provided.
   */
  private find(selector: string): JQuery {
    return this.$container ? $(selector, this.$container) : $(selector);
  }

  private watchAddButton(): void {
    this.$addFeatureValueButton.on('click', () => {
      // Check feature value first, placeholder can not be added
      const $selectedFeatureValue = $('option:selected', this.$featureValueSelector);
      const featureValueId = <string> $selectedFeatureValue.val();

      // Placeholder selected nothing to do
      if (featureValueId === '0') {
        return;
      }

      // Custom value selected but no value in inputs
      if (featureValueId === '-1') {
        const newCustomValues = this.getNewCustomValues();

        if (newCustomValues.length === 0) {
          return;
        }
      }

      // Get selected values first
      const $selectedFeature = $('option:selected', this.$featureSelector);
      const featureId = <string> $selectedFeature.val();
      const featureName = <string> $selectedFeature.text();

      // Check if feature collection is already present for the selected feature
      const $featureRow = $(this.map.featureRowByFeatureId(featureId), this.$collectionRowsContainer);

      // Feature collection not present we must add it
      if (!$featureRow.length) {
        const featurePrototype = this.$collectionContainer.data('prototype');
        const featurePrototypeName = this.$collectionContainer.data('prototypeName');
        // The container keeps track of the next index to use, we increment it right away
        const rowIndex = this.$collectionContainer.data('rowIndex');
        this.$collectionContainer.data('rowIndex', rowIndex + 1);

        const $newFeatureRow = $(featurePrototype.replace(new RegExp(featurePrototypeName, 'g'), rowIndex)).first();
        $newFeatureRow.attr('feature-id', featureId);
        this.$collectionRowsContainer.append($newFeatureRow);
        $(this.map.featureIdInput, $newFeatureRow).val(featureId);
        $(this.map.featureNameInput, $newFeatureRow).val(featureName);
        this.addFeatureValueRow($newFeatureRow, featureId, featureName, featureValueId);
      } else {
        this.addFeatureValueRow($featureRow, featureId, featureName, featureValueId);
      }

      // Display list that can't be empty anymore
      this.$collectionContainer.removeClass('d-none');
      this.resetControls();
      this.notifyChange();
    });
  }

  /**
   * Notify the host form that the feature values changed.
   */
  private notifyChange(): void {
    if (this.onChange) {
      this.onChange();
    }
  }

  private getNewCustomValues(): string[] {
    const newCustomValues: string[] = [];
    $('.js-locale-input', this.$newCustomValuesContainers).each((index: number, localeInputContainer: HTMLElement) => {
      const localeInput = localeInputContainer.querySelector<HTMLInputElement>('input.form-control');

      if (!isUndefined(localeInputContainer.dataset.langId) && localeInput && localeInput.value !== '') {
        const langId = parseInt(localeInputContainer.dataset.langId, 10);
        newCustomValues[langId] = localeInput.value;
      }
    });

    return newCustomValues;
  }

  private addFeatureValueRow($featureRow: JQuery, featureId: string, featureName: string, featureValueId: string): void {
    const rowValuePrototype = $featureRow.data('prototype');
    const rowValuePrototypeName = $featureRow.data('prototypeName');
    // The feature row keeps track of the next index to use for its values, we increment it right away
    const rowIndex = $featureRow.data('rowIndex');
    $featureRow.data('rowIndex', rowIndex + 1);
    const $featureValueRows = $(this.map.featureValueRowByFeatureId(featureId), this.$collectionRowsContainer);
    const $newFeatureValueRow = $(rowValuePrototype.replace(new RegExp(rowValuePrototypeName, 'g'), rowIndex));
    $newFeatureValueRow.attr('feature-id', featureId);

    if ($featureValueRows.length === 0) {
      // If no previous feature values the new one is added after the feature row (which is invisible)
      $featureRow.after($newFeatureValueRow);
    } else {
      // If some previous values were present the new one is added after the last value from the feature
      $featureValueRows.last().after($newFeatureValueRow);
    }

    const $selectedFeatureValue = $('option:selected', this.$featureValueSelector);
    const featureValueName = <string> $selectedFeatureValue.text();

    if (featureValueId !== '-1') {
      $(this.map.featureValueIdInput, $newFeatureValueRow).val(featureValueId);
      $(this.map.featureValueNameInput, $newFeatureValueRow).val(featureValueName);
      $(this.map.featureValueNamePreview, $newFeatureValueRow).text(featureValueName);
      $(this.map.isCustomInput, $newFeatureValueRow).val(0);
      $(this.map.customValuesContainer, $newFeatureValueRow).hide();
    } else {
      $(this.map.featureValueIdInput, $newFeatureValueRow).val('');
      $(this.map.featureValueNameInput, $newFeatureValueRow).val('');
      $(this.map.featureValueNamePreview, $newFeatureValueRow).text('');
      $(this.map.isCustomInput, $newFeatureValueRow).val(1);
      $(this.map.customValuesContainer, $newFeatureValueRow).show();

      const newCustomValues = this.getNewCustomValues();
      newCustomValues.forEach((customValue: string, langId: number) => {
        const customValueInputSelector = this.map.customValueByLangId(langId);
        const $customValueInput = $(customValueInputSelector, $newFeatureValueRow);
        $customValueInput.val(customValue);
      });
    }
    $(this.map.featureNameCell, $newFeatureValueRow).text(featureName);
  }

  private resetControls(): void {
    this.$featureSelector.val(0).trigger('change');
    this.$featureValueSelector.empty();
    this.$featureValueSelector.val('').trigger('change');
    this.$featureValueSelector.prop('disabled', true);
    this.$newCustomValueInputs.val('');
  }

  private watchDeleteButtons(): void {
    $(this.$collectionRowsContainer).on('click', this.map.deleteFeatureValue, (event) => {
      const $deleteButton = $(event.currentTarget);
      const $collectionRow = $deleteButton.closest(this.map.featureValueRow);
      const modal = new (ConfirmModal as any)(
        {
          id: this.deleteModalId,
          confirmTitle: $deleteButton.data('modal-title'),
          confirmMessage: $deleteButton.data('modal-message'),
          confirmButtonLabel: $deleteButton.data('modal-apply'),
          closeButtonLabel: $deleteButton.data('modal-cancel'),
          confirmButtonClass: 'btn-danger',
          closable: true,
        },
        () => {
          const featureId = <string> $collectionRow.attr('feature-id');
          $collectionRow.remove();

          // Check if the collection has some values left
          const $valueRows = $(this.map.featureValueRowByFeatureId(featureId), this.$collectionRowsContainer);

          if ($valueRows.length === 0) {
            const $featureRow = $(this.map.featureRowByFeatureId(featureId), this.$collectionRowsContainer);
            $featureRow.remove();
          }
          this.syncFeatureValueChoices(Number(featureId));
          this.eventEmitter.emit(ProductEventMap.updateSubmitButtonState);
          this.$collectionContainer.toggleClass('d-none', this.$collectionRowsContainer.children().length === 0);
          this.notifyChange();
        },
      );
      modal.show();
    });
  }

  private watchEditButtons(): void {
    $(this.$collectionRowsContainer).on('click', this.map.editFeatureValue, (event) => {
      const $editButton = $(event.currentTarget);
      const $featureValueRow = $editButton.closest(this.map.featureValueRow);
      const featureId = Number($featureValueRow.attr('feature-id'));

      // Disabled while the row is being edited, so the selector is only built once; a disabled
      // button gets no mouseleave, so its tooltip would stay over the selector
      $editButton.pstooltip('hide');
      $editButton.prop('disabled', true);
      this.getFeatureValues(featureId).then(
        (featureValuesData: FeatureValue[]) => {
          // The row may have been deleted while its values were loading
          if ($.contains(document.documentElement, $featureValueRow[0])) {
            this.renderFeatureValueEditor($featureValueRow, featureValuesData);
          }
        },
        () => $editButton.prop('disabled', false),
      );
    });
  }

  /**
   * Replace the value preview of an existing row by a selector of the custom value option and the
   * predefined values, the current one included, so the merchant can change the value of the row
   * without deleting it.
   */
  private renderFeatureValueEditor($featureValueRow: JQuery, featureValuesData: FeatureValue[]): void {
    const $preview = $(this.map.featureValuePreview, $featureValueRow);
    const $editButton = $(this.map.editFeatureValue, $featureValueRow);
    const currentFeatureValueId = Number($(this.map.featureValueIdInput, $featureValueRow).val());
    const selectedFeatureValueIds = this.getFeatureValueIds();

    const $editSelector = $('<select class="form-control"></select>');
    $editSelector.append(
      $('<option></option>').attr('value', -1).text(this.$featureValueSelector.data('customValueLabel')),
    );
    featureValuesData.forEach((featureValue: FeatureValue) => {
      if (featureValue.id !== 0
        && (featureValue.id === currentFeatureValueId || !selectedFeatureValueIds.includes(featureValue.id))) {
        $editSelector.append($('<option></option>').attr('value', featureValue.id).text(featureValue.value));
      }
    });
    $editSelector.val(this.isCustomRow($featureValueRow) ? -1 : currentFeatureValueId);

    $preview.addClass('d-none').after($editSelector);
    $editSelector.select2({width: '100%'});

    $editSelector.on('change', () => {
      const featureValueId = <string> $editSelector.val();

      if (featureValueId === '-1') {
        this.setCustomValue($featureValueRow);
      } else {
        this.setPredefinedValue($featureValueRow, featureValueId, $('option:selected', $editSelector).text());
      }
      this.syncFeatureValueChoices(Number($featureValueRow.attr('feature-id')));
      this.eventEmitter.emit(ProductEventMap.updateSubmitButtonState);
      this.notifyChange();
    });
    $editSelector.on('select2:close', () => {
      // Deferred so select2 finishes its own close handling before being destroyed
      window.setTimeout(() => {
        $editSelector.select2('destroy');
        $editSelector.remove();
        $editButton.prop('disabled', false);

        if (this.isCustomRow($featureValueRow)) {
          $(this.map.customValuesContainer, $featureValueRow).find('.js-locale-input:not(.d-none) input').trigger('focus');
        } else {
          $preview.removeClass('d-none');
        }
      });
    });
    $editSelector.select2('open');
  }

  private isCustomRow($featureValueRow: JQuery): boolean {
    return $(this.map.isCustomInput, $featureValueRow).val() === '1';
  }

  /**
   * Keep the current texts of a custom row, so switching it to a predefined value then back to
   * custom before saving does not lose them.
   */
  private storeCustomValue($featureValueRow: JQuery): void {
    const storedCustomValue: StoredCustomValue = {
      featureValueId: <string> $(this.map.featureValueIdInput, $featureValueRow).val(),
      featureValueName: <string> $(this.map.featureValueNameInput, $featureValueRow).val(),
      customValues: $(this.map.customValuesContainer, $featureValueRow)
        .find('.js-locale-input input')
        .map((index: number, input: HTMLElement) => (<HTMLInputElement> input).value)
        .get(),
    };
    $featureValueRow.data('storedCustomValue', storedCustomValue);
  }

  private setPredefinedValue($featureValueRow: JQuery, featureValueId: string, featureValueName: string): void {
    if (this.isCustomRow($featureValueRow)) {
      this.storeCustomValue($featureValueRow);
    }
    $(this.map.featureValueIdInput, $featureValueRow).val(featureValueId);
    $(this.map.featureValueNameInput, $featureValueRow).val(featureValueName);
    $(this.map.featureValueNamePreview, $featureValueRow).text(featureValueName);
    $(this.map.isCustomInput, $featureValueRow).val(0);
    $(this.map.customValuesContainer, $featureValueRow).addClass('d-none');
  }

  /**
   * Turn the row into a custom one. A row that was custom before gets its value back; a predefined
   * one is prefilled with the current value text in the employee language, the one that text is in,
   * and in the shop default language, which is required; the other languages are left empty in the
   * form (ObjectModel stores the default language text in them). Its id is cleared, so that saving
   * creates a new custom value instead of rewriting the shared predefined one, which other products use.
   */
  private setCustomValue($featureValueRow: JQuery): void {
    if (this.isCustomRow($featureValueRow)) {
      return;
    }
    const storedCustomValue: StoredCustomValue | undefined = $featureValueRow.data('storedCustomValue');
    const $customValuesContainer = $(this.map.customValuesContainer, $featureValueRow);
    const $customValueInputs = $customValuesContainer.find('.js-locale-input input');

    if (storedCustomValue) {
      $(this.map.featureValueIdInput, $featureValueRow).val(storedCustomValue.featureValueId);
      $(this.map.featureValueNameInput, $featureValueRow).val(storedCustomValue.featureValueName);
      $(this.map.featureValueNamePreview, $featureValueRow).text(storedCustomValue.featureValueName);
      $customValueInputs.each((index: number, input: HTMLElement) => {
        $(input).val(storedCustomValue.customValues[index] ?? '');
      });
    } else {
      const predefinedValueName = <string> $(this.map.featureValueNameInput, $featureValueRow).val();
      $(this.map.featureValueIdInput, $featureValueRow).val('');
      $(this.map.featureValueNameInput, $featureValueRow).val('');
      $(this.map.featureValueNamePreview, $featureValueRow).text('');
      $customValueInputs.val('');
      $customValuesContainer.find(`.js-locale-input.js-locale-${window.iso_user} input`).val(predefinedValueName);
      $customValueInputs.filter(`[name$="[${window.default_language}]"]`).val(predefinedValueName);
    }
    $(this.map.isCustomInput, $featureValueRow).val(1);
    $customValuesContainer.removeClass('d-none').show();
  }

  private watchFeatureSelectors(): void {
    this.$featureSelector.on('change', () => {
      this.$addFeatureValueButton.prop('disabled', true);
      const featureId = Number(this.$featureSelector.val());
      this.renderFeatureValueChoices(featureId);
    });

    this.$featureValueSelector.on('change', () => this.updateAddButtonState());
    this.$newCustomValueInputs.on('change keyup', () => this.updateAddButtonState());
  }

  private updateAddButtonState(): void {
    const featureId = Number(this.$featureSelector.val());
    const featureValueId = Number(this.$featureValueSelector.val());
    const newCustomValues = this.getNewCustomValues();

    this.$newCustomValuesContainers.toggleClass('d-none', featureId === 0 || featureValueId !== -1);

    if (featureValueId !== -1) {
      this.$newCustomValueInputs.val('');
    }
    this.$addFeatureValueButton.prop('disabled',
      featureId === 0
      || featureValueId === 0
      || (featureValueId === -1 && newCustomValues.length === 0),
    );
  }

  private renderFeatureValueChoices(featureId: number): void {
    this.$featureValueSelector.val('');
    this.$featureValueSelector.trigger('change');
    this.$featureValueSelector.prop('disabled', true);

    if (!featureId) {
      return;
    }

    if (this.featureValues[featureId]) {
      this.doRenderFeatureValueChoices(this.featureValues[featureId]);
    } else {
      // Hide select2 and display loader
      const $featureSelect2Container = $(`#select2-${this.$featureValueSelector.prop('id')}-container`);
      const $featureSelect2 = $featureSelect2Container.parents('.select2-container');
      this.$featureValueLoader.removeClass('d-none');
      $featureSelect2.addClass('d-none');

      const hideLoader = (): void => {
        this.$featureValueLoader.addClass('d-none');
        $featureSelect2.removeClass('d-none');
      };
      this.getFeatureValues(featureId).then(
        (featureValuesData: FeatureValue[]) => {
          this.doRenderFeatureValueChoices(featureValuesData);
          hideLoader();
        },
        hideLoader,
      );
    }
  }

  /**
   * Rebuild the predefined choices of the add control when it shows the given feature, so a value
   * just picked in a row is not offered twice and a released one is offered again. The pending
   * choice is kept when still available.
   */
  private syncFeatureValueChoices(featureId: number): void {
    if (Number(this.$featureSelector.val()) !== featureId || !this.featureValues[featureId]) {
      return;
    }
    const pendingFeatureValueId = <string> this.$featureValueSelector.val();
    const selectedFeatureValueIds = this.getFeatureValueIds();

    $('option', this.$featureValueSelector).filter((index: number, option: HTMLElement) => (
      Number((<HTMLOptionElement> option).value) > 0
    )).remove();
    this.featureValues[featureId].forEach((featureValue: FeatureValue) => {
      if (featureValue.id !== 0 && !selectedFeatureValueIds.includes(featureValue.id)) {
        this.addFeatureValue(featureValue.value, featureValue.id);
      }
    });

    const isPendingAvailable = $(`option[value="${pendingFeatureValueId}"]`, this.$featureValueSelector).length > 0;
    this.$featureValueSelector.val(isPendingAvailable ? pendingFeatureValueId : 0).trigger('change');
  }

  /**
   * Predefined values of a feature, fetched once per feature then served from the cache.
   */
  private getFeatureValues(featureId: number): Promise<FeatureValue[]> {
    if (this.featureValues[featureId]) {
      return Promise.resolve(this.featureValues[featureId]);
    }

    return new Promise((resolve, reject) => {
      $.get(this.router.generate('admin_feature_get_feature_values', {featureId}))
        .then((featureValuesData: FeatureValue[]) => {
          this.featureValues[featureId] = featureValuesData;
          resolve(featureValuesData);
        }, reject);
    });
  }

  private doRenderFeatureValueChoices(featureValuesData: FeatureValue[]): void {
    this.$featureValueSelector.empty();

    const selectedFeatureValues = this.getFeatureValueIds();
    // Always add placeholder and custom value options, even when no predefined values exist.
    this.addFeatureValue(this.$featureValueSelector.data('placeholderLabel'), 0);
    this.addFeatureValue(this.$featureValueSelector.data('customValueLabel'), -1);

    // Then add the available predefined feature values.
    $.each(featureValuesData, (index, featureValue) => {
      if (featureValue.id !== 0 && !selectedFeatureValues.includes(featureValue.id)) {
        this.addFeatureValue(featureValue.value, featureValue.id);
      }
    });

    this.$featureValueSelector.prop('disabled', false);
    this.$featureValueSelector.val(0).trigger('change');
    this.$featureValueSelector.select2();
  }

  private getFeatureValueIds(): number[] {
    const featureValueIds: number[] = [];
    $(this.map.featureValueIdInput, this.$collectionRowsContainer).each((index, featureValueInput) => {
      if (featureValueInput instanceof HTMLInputElement) {
        featureValueIds.push(parseInt(<string> featureValueInput.value, 10));
      }
    });

    return featureValueIds;
  }

  private addFeatureValue(valueLabel: string, value: number): void {
    this.$featureValueSelector.append(
      $('<option></option>')
        .attr('value', value)
        .text(valueLabel),
    );
  }
}

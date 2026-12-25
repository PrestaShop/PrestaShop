/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import Router from '@components/router';
import {EventEmitter} from '@components/event-emitter';
import eventMap from '@pages/order/create/event-map';
import createOrderMap from './create-order-map';

const {$} = window;

export interface CartAddressIds {
  deliveryAddressId: string;
  invoiceAddressId: string;
}

export interface CartProduct {
  attributeId: number;
  customizationId: number;
  productId: number;
  price?: string;
  newQty?: string;
  prevQty?: number;
}

/**
 * Provides ajax calls for cart editing actions
 * Each method emits an event with updated cart information after success.
 */
export default class CartEditor {
  router: Router;

  private orderMessageSave: Promise<unknown> = Promise.resolve();

  constructor() {
    this.router = new Router();
  }

  /**
   * Changes cart addresses
   *
   * @param {Number} cartId
   * @param {Object} addresses
   */
  changeCartAddresses(cartId: number, addresses: CartAddressIds): void {
    $.post(
      this.router.generate('admin_carts_edit_addresses', {cartId}),
      addresses,
    )
      .then((cartInfo) => EventEmitter.emit(eventMap.cartAddressesChanged, cartInfo),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Stores the order message typed while the order is still being prepared.
   *
   * The cart summary is deliberately not refreshed here: re-rendering it would replace the
   * textarea the user is still typing in.
   *
   * @param {Number} cartId
   * @param {String} orderMessage
   */
  changeOrderMessage(cartId: number, orderMessage: string): void {
    const save = () => $.post(this.router.generate('admin_carts_set_order_message', {cartId}), {
      orderMessage,
    });

    // One request at a time, so an older message cannot be stored after a newer one
    this.orderMessageSave = this.orderMessageSave.then(save, save);
    this.orderMessageSave.catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
    );
  }

  /**
   * Modifies cart delivery option
   *
   * @param {Number} cartId
   * @param {Number} value
   */
  changeDeliveryOption(cartId: number, value: number): void {
    $.post(this.router.generate('admin_carts_edit_carrier', {cartId}), {
      carrierId: value,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.cartDeliveryOptionChanged, cartInfo),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Changes cart free shipping value
   *
   * @param {Number} cartId
   */
  updateDeliveryOptions(cartId: number): void {
    const switchInput = $(
      createOrderMap.freeShippingSwitch,
    )[1] as HTMLInputElement;
    const freeShippingEnabled = switchInput.checked;
    const isAGiftEnabled = $(createOrderMap.isAGiftSwitchValue).val() === '1';
    const useRecycledPackagingEnabled = $(createOrderMap.recycledPackagingSwitchValue).val() === '1';
    const giftMessage = $(createOrderMap.giftMessageField).val();

    $.post(
      this.router.generate('admin_carts_set_delivery_settings', {cartId}),
      {
        freeShipping: freeShippingEnabled,
        isAGift: isAGiftEnabled,
        useRecycledPackaging: useRecycledPackagingEnabled,
        giftMessage,
      },
    )
      .then((cartInfo) => EventEmitter.emit(eventMap.cartDeliverySettingChanged, cartInfo),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Adds cart rule to cart
   *
   * @param {Number} cartRuleId
   * @param {Number} cartId
   */
  addCartRuleToCart(cartRuleId: number, cartId: number): void {
    $.post(this.router.generate('admin_carts_add_cart_rule', {cartId}), {
      cartRuleId,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.cartRuleAdded, cartInfo))
      .catch((response: Record<string, any>) => EventEmitter.emit(
        eventMap.cartRuleFailedToAdd,
        response.responseJSON.message,
      ),
      );
  }

  /**
   * Removes cart rule from cart
   *
   * @param {Number} cartRuleId
   * @param {Number} cartId
   */
  removeCartRuleFromCart(cartRuleId: number, cartId: number): void {
    $.post(
      this.router.generate('admin_carts_delete_cart_rule', {
        cartId,
        cartRuleId,
      }),
    )
      .then((cartInfo) => EventEmitter.emit(eventMap.cartRuleRemoved, cartInfo))
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Adds product to cart
   *
   * @param {Number} cartId
   * @param {Object} data
   */
  addProduct(cartId: number, data: Record<string, any>): void {
    let fileSizeHeader = '';

    if (!$.isEmptyObject(data.fileSizes)) {
      fileSizeHeader = JSON.stringify(data.fileSizes);
    }

    $.ajax(this.router.generate('admin_carts_add_product', {cartId}), {
      headers: {
        // Adds custom headers with submitted file sizes, to track if all files reached server side.
        'file-sizes': fileSizeHeader,
      },
      method: 'POST',
      data: data.product,
      processData: false,
      contentType: false,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.productAddedToCart, cartInfo),
      )
      .catch((response: Record<string, any>) => EventEmitter.emit(
        eventMap.productAddToCartFailed,
        response.responseJSON.message,
      ),
      );
  }

  /**
   * Removes product from cart
   *
   * @param {Number} cartId
   * @param {Object} product
   */
  removeProductFromCart(cartId: number, product: CartProduct): void {
    $.post(this.router.generate('admin_carts_delete_product', {cartId}), {
      productId: product.productId,
      attributeId: product.attributeId,
      customizationId: product.customizationId,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.productRemovedFromCart, {
        cartInfo,
        product,
      }),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Changes product price in cart
   *
   * @param {Number} cartId
   * @param {Number} customerId
   * @param {Object} product the updated product
   */
  changeProductPrice(
    cartId: number,
    customerId: number,
    product: CartProduct,
  ): void {
    $.post(
      this.router.generate('admin_carts_edit_product_price', {
        cartId,
        productId: product.productId,
        productAttributeId: product.attributeId,
      }),
      {
        newPrice: product.price,
        customerId,
      },
    )
      .then((cartInfo) => EventEmitter.emit(eventMap.productPriceChanged, cartInfo),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }

  /**
   * Updates product quantity in cart
   *
   * @param cartId
   * @param product
   */
  changeProductQty(cartId: number, product: CartProduct): void {
    $.post(
      this.router.generate('admin_carts_edit_product_quantity', {
        cartId,
        productId: product.productId,
      }),
      {
        newQty: product.newQty,
        attributeId: product.attributeId,
        customizationId: product.customizationId,
      },
    )
      .then((cartInfo) => EventEmitter.emit(eventMap.productQtyChanged, {cartInfo, product}),
      )
      .catch((response) => EventEmitter.emit(eventMap.productQtyChangeFailed, response),
      );
  }

  /**
   * Changes cart currency
   *
   * @param {Number} cartId
   * @param {Number} currencyId
   */
  changeCartCurrency(cartId: number, currencyId: number): void {
    $(createOrderMap.cartCurrencySelect).data('selectedCurrencyId', currencyId);

    $.post(this.router.generate('admin_carts_edit_currency', {cartId}), {
      currencyId,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.cartCurrencyChanged, cartInfo),
      )
      .catch((response) => EventEmitter.emit(eventMap.cartCurrencyChangeFailed, response),
      );
  }

  /**
   * Changes cart language
   *
   * @param {Number} cartId
   * @param {Number} languageId
   */
  changeCartLanguage(cartId: number, languageId: number): void {
    $.post(this.router.generate('admin_carts_edit_language', {cartId}), {
      languageId,
    })
      .then((cartInfo) => EventEmitter.emit(eventMap.cartLanguageChanged, cartInfo),
      )
      .catch((response: Record<string, any>) => window.showErrorMessage(response.responseJSON.message),
      );
  }
}

# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s order --tags order-confirmation
@restore-all-tables-before-feature
@clear-cache-before-feature
@order-confirmation
Feature: Send an order confirmation at checkout and resend it from the back office

  Scenario: The customer receives the purchased combination and voucher at checkout and on resend after catalog deletion
    Given shop configuration for "PS_MAIL_METHOD" is set to 2
    And shop configuration for "PS_MAIL_SUBJECT_PREFIX" is set to 0
    And I am logged in as "test@prestashop.com" employee
    And there is a currency named "usd" with iso code "USD" and exchange rate of 1.0
    And the current currency is "USD"
    And country "US" is enabled
    And the module "dummy_payment" is installed
    And there is customer "customer" with email "pub@prestashop.com"
    And customer "customer" has address in "US" country
    And I create an empty cart "cart" for customer "customer"
    And I select "US" address as delivery and invoice address for customer "customer" in cart "cart"
    And shop configuration for "PS_TAX" is set to 0
    And shop configuration for "PS_SHIPPING_FREE_PRICE" is set to 1
    And shop configuration for "PS_CART_RULE_FEATURE_ACTIVE" is set to 1
    And there is a product in the catalog named "Confirmation shirt" with a price of 20.00 and 10 items in stock
    And product "Confirmation shirt" has combinations with following details:
      | reference | quantity | attributes |
      | SHIRT-L   | 10       | Size:L     |
    And I add 2 items of combination "SHIRT-L" of the product "Confirmation shirt" to the cart "cart"
    And there is a cart rule "voucher" with following properties:
      | name[en-US]       | Shirt voucher |
      | code              | SHIRT5        |
      | discount_amount   | 5             |
      | discount_currency | usd           |
    And I use a voucher "voucher" on the cart "cart"
    And I clear the test mailbox
    When I add order "order" from cart "cart" with "dummy_payment" payment method and "Awaiting Cash On Delivery validation" order status
    Then "pub@prestashop.com" should receive one confirmation for order "order" with the following lines:
      | SHIRT-L Confirmation shirt (Size: L) |
      | $20.00 2 $40.00                      |
      | Shirt voucher -$5.00                 |
      | Total paid $35.00                    |
    When I delete product "Confirmation shirt" from catalogue
    And I clear the test mailbox
    And I resend the confirmation for order "order"
    Then "pub@prestashop.com" should receive one confirmation for order "order" with the following lines:
      | SHIRT-L Confirmation shirt (Size: L) |
      | $20.00 2 $40.00                      |
      | Shirt voucher -$5.00                 |
      | Total paid $35.00                    |

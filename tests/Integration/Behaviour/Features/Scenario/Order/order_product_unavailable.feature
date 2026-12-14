# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s order --tags order-product-unavailable
@restore-all-tables-before-feature
@reset-all-tables-before-scenario
@clear-cache-before-feature
@order-product-unavailable
Feature: Change the quantity of an order line whose product can no longer be ordered
  In order to keep an order consistent with what can still be sold
  As a BO user or an Admin API client
  I need an increase of such a line to be refused with its reason, and a decrease to be accepted

  Background:
    Given email sending is disabled
    And the current currency is "USD"
    And country "US" is enabled
    And the module "dummy_payment" is installed
    And I am logged in as "test@prestashop.com" employee
    And there is customer "testCustomer" with email "pub@prestashop.com"
    And customer "testCustomer" has address in "US" country
    And I create an empty cart "dummy_cart" for customer "testCustomer"
    And I select "US" address as delivery and invoice address for customer "testCustomer" in cart "dummy_cart"
    And I add 2 products "Mug The best is yet to come" to the cart "dummy_cart"
    And I add order "bo_order1" with the following details:
      | cart                | dummy_cart       |
      | message             | test             |
      | payment module name | dummy_payment    |
      | status              | Payment accepted |
    And I update product "Mug The best is yet to come" with following values:
      | available_for_order | false |

  Scenario: Increasing the quantity is refused and leaves the order untouched
    When I edit product "Mug The best is yet to come" to order "bo_order1" with following products details:
      | amount | 3     |
      | price  | 11.90 |
    Then I should get error that product "Mug The best is yet to come" is no longer available for order
    And order "bo_order1" should contain 2 products "Mug The best is yet to come"

  Scenario: Decreasing the quantity is accepted
    When I edit product "Mug The best is yet to come" to order "bo_order1" with following products details:
      | amount | 1     |
      | price  | 11.90 |
    Then order "bo_order1" should contain 1 product "Mug The best is yet to come"

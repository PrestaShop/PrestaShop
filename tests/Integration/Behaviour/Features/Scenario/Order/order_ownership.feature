# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s order --tags order-ownership
@restore-all-tables-before-feature
@reset-all-tables-before-scenario
@clear-cache-before-feature
@order-ownership
Feature: An order command only accepts the objects of its own order
  In order to keep orders apart
  As a BO user or an Admin API client
  I need the order commands to refuse the history entry, carrier line, invoice or address of another order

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
    And I create customer "otherCustomer" with following details:
      | firstName | otherFirstName       |
      | lastName  | otherLastName        |
      | email     | other@mailexample.eu |
      | password  | secret               |
    And I add new address to customer "otherCustomer" with following details:
      | Address alias | other-customer-address      |
      | First name    | otherFirstName              |
      | Last name     | otherLastName               |
      | Address       | Work address st. 1234567890 |
      | City          | Birmingham                  |
      | Country       | United States               |
      | State         | Alabama                     |
      | Postal code   | 12345                       |
    And I create an empty cart "other_cart" for customer "otherCustomer"
    And I select "US" address as delivery and invoice address for customer "otherCustomer" in cart "other_cart"
    And I add 1 products "Mug The best is yet to come" to the cart "other_cart"
    And I add order "bo_order2" with the following details:
      | cart                | other_cart       |
      | message             | test             |
      | payment module name | dummy_payment    |
      | status              | Payment accepted |

  Scenario: Resending the e-mail of a status of the same order is accepted
    When I resend to order "bo_order1" the email of the last status of order "bo_order1"
    Then I should get no order error

  Scenario: Resending the e-mail of a status of another order is refused
    When I resend to order "bo_order1" the email of the last status of order "bo_order2"
    Then I should get an order error with message "The order history entry does not belong to the order."

  Scenario: Resending the e-mail of a status that is not the one of the history entry is refused
    When I resend to order "bo_order1" the email of its last history entry with the canceled status
    Then I should get an order error with message "The order status does not match the order history entry."

  Scenario: Resending the e-mail of an order history entry that does not exist is refused
    When I resend to order "bo_order1" the email of an order history entry that does not exist
    Then I should get an order error with message "The order history entry does not belong to the order."

  Scenario: Updating the shipping details with the carrier line of another order is refused
    When I update order "bo_order1" shipping details with the order carrier of order "bo_order2"
    Then I should get an order error with message "The order carrier ID is invalid."

  Scenario: Updating the shipping details of a carrier line sets the tracking number on that line
    Given order "bo_order1" has a second carrier line
    When I update the tracking number of the second carrier line of order "bo_order1" to "TRACKING-2"
    Then I should get no order error
    And the second carrier line of order "bo_order1" should have tracking number "TRACKING-2"
    And the first carrier line of order "bo_order1" should have tracking number ""

  Scenario: Updating the shipping details with a carrier that does not exist is refused
    When I update order "bo_order1" shipping details with a carrier that does not exist
    Then I should get an order error with message "The carrier is invalid."

  Scenario: Paying an order on the invoice of another order is refused
    When I pay order "bo_order1" on the first invoice of order "bo_order2"
    Then I should get an order error with message "The invoice is invalid."

  Scenario: Adding a discount on the invoice of another order is refused
    When I add an amount discount to order "bo_order1" on the first invoice of order "bo_order2"
    Then I should get an order error with message "You cannot use this invoice for the order"

  Scenario: Using the address of another customer is refused
    When I try to change order "bo_order1" shipping address to "other-customer-address"
    Then I should get an order error with message "New delivery address does not belong to the customer of the order"
    When I try to change order "bo_order1" invoice address to "other-customer-address"
    Then I should get an order error with message "New invoice address does not belong to the customer of the order"

  Scenario: Using a deleted address of the customer of the order is refused
    Given I reference order "bo_order1" delivery address as "bo_order1_address"
    When I delete address "bo_order1_address"
    Then customer "testCustomer" should have 1 deleted addresses
    When I try to change order "bo_order1" shipping address to "bo_order1_address"
    Then I should get an order error with message "New delivery address does not belong to the customer of the order"
    When I try to change order "bo_order1" invoice address to "bo_order1_address"
    Then I should get an order error with message "New invoice address does not belong to the customer of the order"

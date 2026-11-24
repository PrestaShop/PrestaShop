# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s business_entity --tags business-entity-multishop
@restore-all-tables-before-feature
@restore-shops-after-feature
@clear-cache-after-feature
@business-entity-multishop
Feature: Business identifiers already used in another shop
  In order to keep shops apart
  As a BO user
  I must only be told about business identifiers already used in the shops of my context

  Background:
    Given I enable multishop feature
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I set up shop context to single shop shop1

  Scenario: A business identifier used in another shop is not reported
    Given I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    And there is a business entity with the following details:
      | name                | Shop2 Holder     |
      | legal_name          | Shop2 Holder SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
      | shop                | shop2            |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR66666666666 |
    And I add the business entity
    When I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | FR66666666666 |
    Then they should not be used by any other business entity

  Scenario: A business identifier also carried by a business entity of another shop is still reported
    Given I add a shop "shop4" with name "test_shop4" and color "red" for the group "default_shop_group"
    And there is a business entity with the following details:
      | name                | Shop1 Carrier     |
      | legal_name          | Shop1 Carrier SAS |
      | status              | active            |
      | billing_as_shipping | 1                 |
      | shop                | shop1             |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 4 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR68686868686 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Shop4 Editor     |
      | legal_name          | Shop4 Editor SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
      | shop                | shop4            |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 5 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR68686868686 |
    And I add the business entity
    When I check the following business identifiers of "Shop4 Editor" against country 8:
      | label      | value         |
      | VAT number | FR68686868686 |
    Then they should already be used by the business entity "Shop1 Carrier"

  Scenario: Without a country, a business entity of another shop resolves no billing country
    Given I add a shop "shop3" with name "test_shop3" and color "green" for the group "default_shop_group"
    And there is a business entity with the following details:
      | name                | Shop1 Holder     |
      | legal_name          | Shop1 Holder SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
      | shop                | shop1            |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 2 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR67676767676 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Shop3 Editor     |
      | legal_name          | Shop3 Editor SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
      | shop                | shop3            |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 3 Main St | Paris | 75001    | 8          | 1          |
    And I add the business entity
    When I check the following business identifiers of "Shop3 Editor" without country:
      | label      | value         |
      | VAT number | FR67676767676 |
    Then they should not be used by any other business entity

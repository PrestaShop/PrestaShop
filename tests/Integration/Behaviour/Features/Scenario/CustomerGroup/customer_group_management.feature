# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s customer_group --tags customer-group-management
@customer-group-management
@restore-all-tables-before-feature
@restore-shops-after-feature
@restore-languages-after-feature
@clear-cache-after-feature
Feature: CustomerGroup Management
  PrestaShop allows BO users to manage customer groups in the Customers > Customers > Groups page
  As a BO user
  I must be able to create customer groups

  Background:
    Given groups feature is activated
    And I enable multishop feature
    And language "fr" with locale "fr-FR" exists
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    And I add a shop "shop3" with name "test_shop3" and color "red" for the group "default_shop_group"
    And I add a shop "shop4" with name "test_shop4" and color "red" for the group "default_shop_group"

  Scenario: Create a simple customer group
    When I create a customer group "CustomerGroup1" with the following details:
      | name[en-US]             | Name EN           |
      | name[fr-FR]             | Name FR           |
      | reduction               | 1.23              |
      | displayPriceTaxExcluded | true              |
      | showPrice               | true              |
      | shopIds                 | shop1,shop2,shop4 |
    # See CustomerGroupFeatureContext::transformEditableCustomerGroup
    Then customer group "CustomerGroup1" have the following values:
      | customer group          | value             |
      | reference_id            | CustomerGroup1    |
      | name[en-US]             | Name EN           |
      | name[fr-FR]             | Name FR           |
      | reduction               | 1.23              |
      | displayPriceTaxExcluded | true              |
      | showPrice               | true              |
      | shopIds                 | shop1,shop2,shop4 |

  Scenario: Update the created customer group
    When I update customer group "CustomerGroup1" with the following details:
      | name[en-US]             | New Name EN |
      | name[fr-FR]             | New Name FR |
      | reduction               | 2.56        |
      | displayPriceTaxExcluded | false       |
      | showPrice               | false       |
      | shopIds                 | shop2,shop3 |
    Then customer group "CustomerGroup1" have the following values:
      | customer group          | value          |
      | reference_id            | CustomerGroup1 |
      | name[en-US]             | New Name EN    |
      | name[fr-FR]             | New Name FR    |
      | reduction               | 2.56           |
      | displayPriceTaxExcluded | false          |
      | showPrice               | false          |
      | shopIds                 | shop2,shop3    |
    # Test partial update
    When I update customer group "CustomerGroup1" with the following details:
      | displayPriceTaxExcluded | true |
      | showPrice               | true |
    Then customer group "CustomerGroup1" have the following values:
      | customer group          | value          |
      | reference_id            | CustomerGroup1 |
      | name[en-US]             | New Name EN    |
      | name[fr-FR]             | New Name FR    |
      | reduction               | 2.56           |
      | displayPriceTaxExcluded | true           |
      | showPrice               | true           |
      | shopIds                 | shop2,shop3    |
    # Test partial update
    When I update customer group "CustomerGroup1" with the following details:
      | name[en-US] | Partial New Name EN |
    Then customer group "CustomerGroup1" have the following values:
      | customer group          | value               |
      | reference_id            | CustomerGroup1      |
      | name[en-US]             | Partial New Name EN |
      | name[fr-FR]             | New Name FR         |
      | reduction               | 2.56                |
      | displayPriceTaxExcluded | true                |
      | showPrice               | true                |
      | shopIds                 | shop2,shop3         |

  Scenario: The reduction must be between 0 and 100
    When I create a customer group "InvalidCustomerGroup" with the following details:
      | name[en-US]             | Name EN |
      | name[fr-FR]             | Name FR |
      | reduction               | 150     |
      | displayPriceTaxExcluded | true    |
      | showPrice               | true    |
      | shopIds                 | shop1   |
    Then I should get an error that the customer group reduction is invalid
    When I create a customer group "InvalidCustomerGroup" with the following details:
      | name[en-US]             | Name EN |
      | name[fr-FR]             | Name FR |
      | reduction               | -1      |
      | displayPriceTaxExcluded | true    |
      | showPrice               | true    |
      | shopIds                 | shop1   |
    Then I should get an error that the customer group reduction is invalid
    When I create a customer group "CustomerGroup2" with the following details:
      | name[en-US]             | Name EN |
      | name[fr-FR]             | Name FR |
      | reduction               | 0       |
      | displayPriceTaxExcluded | true    |
      | showPrice               | true    |
      | shopIds                 | shop1   |
    And I update customer group "CustomerGroup2" with the following details:
      | reduction | 150 |
    Then I should get an error that the customer group reduction is invalid
    When I update customer group "CustomerGroup2" with the following details:
      | reduction | -1 |
    Then I should get an error that the customer group reduction is invalid
    When I update customer group "CustomerGroup2" with the following details:
      | reduction | 100 |
    Then customer group "CustomerGroup2" have the following values:
      | customer group          | value          |
      | reference_id            | CustomerGroup2 |
      | name[en-US]             | Name EN        |
      | name[fr-FR]             | Name FR        |
      | reduction               | 100            |
      | displayPriceTaxExcluded | true           |
      | showPrice               | true           |
      | shopIds                 | shop1          |

  Scenario: Delete the customer group
    Given customer group CustomerGroup1 exists
    When I delete customer group CustomerGroup1
    Then customer group CustomerGroup1 does not exist

  Scenario: The default customer groups cannot be deleted
    Given the default customer groups for all shops are referenced as "visitors_group", "guests_group" and "customers_group"
    When I delete customer group "visitors_group"
    Then I should get an error that a default customer group cannot be deleted
    And customer group "visitors_group" exists
    When I delete customer group "guests_group"
    Then I should get an error that a default customer group cannot be deleted
    And customer group "guests_group" exists
    When I delete customer group "customers_group"
    Then I should get an error that a default customer group cannot be deleted
    And customer group "customers_group" exists

  Scenario: The default customer group of another shop cannot be deleted
    Given the default customer groups for all shops are referenced as "visitors_group", "guests_group" and "customers_group"
    And I create a customer group "shop2_visitors_group" with the following details:
      | name[en-US]             | Shop2 visitors |
      | name[fr-FR]             | Shop2 visitors |
      | reduction               | 0              |
      | displayPriceTaxExcluded | true           |
      | showPrice               | true           |
      | shopIds                 | shop2          |
    And the default customer groups for shop "shop2" are "shop2_visitors_group", "guests_group" and "customers_group"
    When I delete customer group "shop2_visitors_group"
    Then I should get an error that a default customer group cannot be deleted
    And customer group "shop2_visitors_group" exists
    When the default customer groups for shop "shop2" are "visitors_group", "guests_group" and "customers_group"
    And I delete customer group "shop2_visitors_group"
    Then customer group "shop2_visitors_group" does not exist

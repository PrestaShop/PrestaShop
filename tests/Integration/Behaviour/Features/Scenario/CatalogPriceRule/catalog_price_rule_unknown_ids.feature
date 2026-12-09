#./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s catalog_price_rule --tags catalog-price-rule-unknown-ids
@restore-all-tables-before-feature
@clear-cache-before-feature
@catalog-price-rule
@catalog-price-rule-unknown-ids

Feature: Report unknown catalog price rules and products
  As an employee
  I need an unknown catalog price rule or product to be reported as not found, and a bulk delete to go through every rule it can delete

  Background:
    Given language with iso code "en" is the default one
    And shop "testShop" with name "test_shop" exists
    And there is a currency named "usd" with iso code "USD" and exchange rate of 0.92
    And country "UnitedStates" with iso code "US" exists
    And group "visitor" named "Visitor" exists
    And I add catalog price rule "rule1" with following details:
      | name            | first rule   |
      | currency        | usd          |
      | country         | UnitedStates |
      | group           | visitor      |
      | from quantity   | 1            |
      | reduction type  | amount       |
      | reduction value | 10           |
      | shop            | testShop     |
      | includes tax    | true         |
      | price           | 50           |
    And I add catalog price rule "rule2" with following details:
      | name            | second rule  |
      | currency        | usd          |
      | country         | UnitedStates |
      | group           | visitor      |
      | from quantity   | 1            |
      | reduction type  | amount       |
      | reduction value | 5            |
      | shop            | testShop     |
      | includes tax    | true         |
      | price           | 50           |

  Scenario: Editing an unknown catalog price rule reports it as not found
    When I edit the catalog price rule with id 99999 setting the name "renamed rule"
    Then I should get error that catalog price rule was not found

  Scenario: A bulk delete deletes every existing rule and reports the unknown one
    When I bulk delete catalog price rules "rule2,99999,rule1"
    Then I should get a bulk error that catalog price rule with id 99999 was not found
    And catalog price rule "rule1" should not exist
    And catalog price rule "rule2" should not exist

  Scenario: Listing the catalog price rules of an unknown product reports the product as not found
    When I list the catalog price rules with language "en" of the product with id 99999
    Then I should get error that the product of the catalog price rules was not found

# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s currency --tags currency-multishop
@restore-all-tables-before-feature
@clear-cache-before-feature
@reboot-kernel-before-feature
@restore-shops-after-feature
@restore-currencies-after-feature
@clear-cache-after-feature
@currency-multishop
Feature: Currency management in multistore
  As a BO user
  I must not be able to disable the default currency of any shop

  Background:
    Given I enable multishop feature
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_second_shop" and color "red" for the group "default_shop_group"
    And single shop context is loaded
    And language "language1" with locale "en-US" exists
    And language "language2" with locale "fr-FR" exists

  Scenario: The default currency of another shop cannot be disabled by an edit that keeps the shop associations
    When I add new currency "currency1" with following properties:
      | iso_code         | GBP       |
      | exchange_rate    | 0.88      |
      | name             | Pound     |
      | symbol           | £         |
      | is_enabled       | 1         |
      | is_unofficial    | 0         |
      | shop_association | shop1     |
    And currency "currency1" is the default currency of shop "shop2"
    When I edit currency "currency1" with following properties:
      | is_enabled | 0 |
    Then I should get error that the default currency of another shop cannot be disabled
    And currency "currency1" should have status enabled

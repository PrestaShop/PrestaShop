# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s customer_group --tags customer-group-reductions-and-modules
@customer-group-reductions-and-modules
@restore-all-tables-before-feature
@clear-cache-after-feature
Feature: Customer group category reductions and authorized modules
  PrestaShop allows BO users to give the members of a customer group a discount per category
  and to choose which modules they can use in the front office
  As a BO user
  I must be able to manage the category reductions and the authorized modules of a customer group

  Background:
    Given groups feature is activated
    And shop "shop1" with name "test_shop" exists
    And category "men" in default language named "Men" exists
    And category "art" in default language named "Art" exists
    And category "accessories" in default language named "Accessories" exists
    And the module with technical name "bankwire" exists
    And the module with technical name "ps_banner" exists
    And the module with technical name "ps_emailsubscription" exists

  Scenario: A new group has no category reduction and is authorized to use every installed module
    When I create a customer group "DefaultGroup" with the following details:
      | name[en-US]             | Default group |
      | reduction               | 0             |
      | displayPriceTaxExcluded | false         |
      | showPrice               | true          |
      | shopIds                 | shop1         |
    Then customer group "DefaultGroup" should have no category reductions
    And customer group "DefaultGroup" should have no cached product reductions
    And customer group "DefaultGroup" should have all the installed modules authorized

  Scenario: Replace the category reductions of a group
    When I create a customer group "ReductionGroup" with the following details:
      | name[en-US]             | Reduction group |
      | reduction               | 0               |
      | displayPriceTaxExcluded | false           |
      | showPrice               | true            |
      | shopIds                 | shop1           |
    And I set the category reductions of customer group "ReductionGroup" to "men:15, accessories:20"
    Then customer group "ReductionGroup" should have the following category reductions:
      | category    | reduction |
      | men         | 15        |
      | accessories | 20        |
    And customer group "ReductionGroup" should have access to category "men"
    And customer group "ReductionGroup" should have access to category "accessories"
    And the products of category "men" should have a cached reduction of 15% for customer group "ReductionGroup"
    And the products of category "accessories" should have a cached reduction of 20% for customer group "ReductionGroup"
    When I set the category reductions of customer group "ReductionGroup" to "accessories:5"
    Then customer group "ReductionGroup" should have the following category reductions:
      | category    | reduction |
      | accessories | 5         |
    And the products of category "accessories" should have a cached reduction of 5% for customer group "ReductionGroup"
    # Updating other fields leaves the category reductions untouched
    When I update customer group "ReductionGroup" with the following details:
      | name[en-US] | Renamed reduction group |
    Then customer group "ReductionGroup" should have the following category reductions:
      | category    | reduction |
      | accessories | 5         |
    When I remove all the category reductions of customer group "ReductionGroup"
    Then customer group "ReductionGroup" should have no category reductions
    And customer group "ReductionGroup" should have no cached product reductions

  Scenario: Invalid category reductions are refused
    When I create a customer group "InvalidReductionGroup" with the following details:
      | name[en-US]             | Invalid reduction group |
      | reduction               | 0                       |
      | displayPriceTaxExcluded | false                   |
      | showPrice               | true                    |
      | shopIds                 | shop1                   |
    And I set the category reductions of customer group "InvalidReductionGroup" to "men:101"
    Then I should get an error that the category reduction is invalid
    When I set the category reductions of customer group "InvalidReductionGroup" to "men:-1"
    Then I should get an error that the category reduction is invalid
    When I set the category reductions of customer group "InvalidReductionGroup" to "men:10, men:20"
    Then I should get an error that the category already has a reduction
    When I set the category reductions of customer group "InvalidReductionGroup" to "999999:10"
    Then I should get an error that the category was not found
    And customer group "InvalidReductionGroup" should have no category reductions

  Scenario: Replace the authorized modules of a group
    When I create a customer group "ModuleGroup" with the following details:
      | name[en-US]             | Module group |
      | reduction               | 0            |
      | displayPriceTaxExcluded | false        |
      | showPrice               | true         |
      | shopIds                 | shop1        |
    And I set the authorized modules of customer group "ModuleGroup" to "ps_emailsubscription"
    Then customer group "ModuleGroup" should have the authorized modules "ps_emailsubscription"
    # Updating other fields leaves the authorized modules untouched
    When I update customer group "ModuleGroup" with the following details:
      | showPrice | false |
    Then customer group "ModuleGroup" should have the authorized modules "ps_emailsubscription"
    When I remove all the authorized modules of customer group "ModuleGroup"
    Then customer group "ModuleGroup" should have no authorized modules

  Scenario: An unknown module cannot be authorized
    When I create a customer group "UnknownModuleGroup" with the following details:
      | name[en-US]             | Unknown module group |
      | reduction               | 0                    |
      | displayPriceTaxExcluded | false                |
      | showPrice               | true                 |
      | shopIds                 | shop1                |
    And I set the authorized modules of customer group "UnknownModuleGroup" to "999999"
    Then I should get an error that the module was not found
    And customer group "UnknownModuleGroup" should have all the installed modules authorized

  Scenario: The authorized modules are set per shop
    Given I enable multishop feature
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    And I add a shop "shop3" with name "test_shop3" and color "red" for the group "default_shop_group"
    When I create a customer group "MultiShopGroup" with the following details:
      | name[en-US]             | Multi shop group   |
      | reduction               | 0                  |
      | displayPriceTaxExcluded | false              |
      | showPrice               | true               |
      | shopIds                 | shop1,shop2        |
    And I set the authorized modules of customer group "MultiShopGroup" to "bankwire,ps_banner"
    Then customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    And customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop2"
    When I set the authorized modules of customer group "MultiShopGroup" to "ps_emailsubscription" for shop "shop2"
    Then customer group "MultiShopGroup" should have the authorized modules "ps_emailsubscription" for shop "shop2"
    And customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    # All shops reads the modules authorized in at least one shop of the group
    And customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner,ps_emailsubscription"
    # Saving from all shops only applies the modules switched on or off, the other differences between the shops are kept
    When I set the authorized modules of customer group "MultiShopGroup" to "bankwire,ps_banner,ps_emailsubscription"
    And I update customer group "MultiShopGroup" with the following details:
      | name[en-US] | Renamed multi shop group |
    Then customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    And customer group "MultiShopGroup" should have the authorized modules "ps_emailsubscription" for shop "shop2"
    When I set the authorized modules of customer group "MultiShopGroup" to "bankwire,ps_emailsubscription"
    Then customer group "MultiShopGroup" should have the authorized modules "bankwire" for shop "shop1"
    And customer group "MultiShopGroup" should have the authorized modules "ps_emailsubscription" for shop "shop2"
    When I set the authorized modules of customer group "MultiShopGroup" to "bankwire,ps_banner,ps_emailsubscription"
    Then customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    And customer group "MultiShopGroup" should have the authorized modules "ps_banner,ps_emailsubscription" for shop "shop2"
    # A shop the group is not associated to gets no modules
    When I set the authorized modules of customer group "MultiShopGroup" to "bankwire" for shop "shop3"
    Then customer group "MultiShopGroup" should have no authorized modules for shop "shop3"
    And customer group "MultiShopGroup" should have the authorized modules "ps_banner,ps_emailsubscription" for shop "shop2"
    # A shop added to the group authorizes every installed module, like on creation, the other shops keep theirs
    When I update customer group "MultiShopGroup" with the following details:
      | shopIds | shop1,shop2,shop3 |
    Then customer group "MultiShopGroup" should have all the installed modules authorized for shop "shop3"
    And customer group "MultiShopGroup" should have the authorized modules "ps_banner,ps_emailsubscription" for shop "shop2"
    And customer group "MultiShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    # The switches also apply to a shop added within the constraint, when the group had a shop in it
    When I create a customer group "AddedShopGroup" with the following details:
      | name[en-US]             | Added shop group |
      | reduction               | 0                |
      | displayPriceTaxExcluded | false            |
      | showPrice               | true             |
      | shopIds                 | shop1            |
    And I set the authorized modules of customer group "AddedShopGroup" to "bankwire,ps_banner"
    Then customer group "AddedShopGroup" should have the authorized modules "bankwire,ps_banner" for shop "shop1"
    When I update customer group "AddedShopGroup" with the following details:
      | shopIds           | shop1,shop2 |
      | authorizedModules | bankwire    |
    Then customer group "AddedShopGroup" should have the authorized modules "bankwire" for shop "shop1"
    And customer group "AddedShopGroup" should have the authorized modules "bankwire" for shop "shop2"
    # Switched from a shop the group did not have, the modules were read from no shop: the added shop gets every installed module
    When I update customer group "AddedShopGroup" with the following details:
      | shopIds                | shop1,shop2,shop3 |
      | authorizedModules      | ps_banner         |
      | authorizedModulesShops | shop3             |
    Then customer group "AddedShopGroup" should have all the installed modules authorized for shop "shop3"
    And customer group "AddedShopGroup" should have the authorized modules "bankwire" for shop "shop1"
    And customer group "AddedShopGroup" should have the authorized modules "bankwire" for shop "shop2"
    # One shop added within the constraint gets the switches, another one added outside of it gets every installed module
    When I create a customer group "MixedShopGroup" with the following details:
      | name[en-US]             | Mixed shop group |
      | reduction               | 0                |
      | displayPriceTaxExcluded | false            |
      | showPrice               | true             |
      | shopIds                 | shop1            |
    And I set the authorized modules of customer group "MixedShopGroup" to "bankwire,ps_banner"
    And I update customer group "MixedShopGroup" with the following details:
      | shopIds                | shop1,shop2,shop3 |
      | authorizedModules      | bankwire          |
      | authorizedModulesShops | shop1,shop2       |
    Then customer group "MixedShopGroup" should have the authorized modules "bankwire" for shop "shop1"
    And customer group "MixedShopGroup" should have the authorized modules "bankwire" for shop "shop2"
    And customer group "MixedShopGroup" should have all the installed modules authorized for shop "shop3"

  Scenario: A shop given twice is associated once
    Given I enable multishop feature
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    When I create a customer group "RepeatedShopGroup" with the following details:
      | name[en-US]             | Repeated shop group |
      | reduction               | 0                   |
      | displayPriceTaxExcluded | false               |
      | showPrice               | true                |
      | shopIds                 | shop1,shop1         |
    Then customer group "RepeatedShopGroup" should have all the installed modules authorized for shop "shop1"
    When I set the authorized modules of customer group "RepeatedShopGroup" to "bankwire"
    And I update customer group "RepeatedShopGroup" with the following details:
      | shopIds | shop1,shop2,shop2 |
    Then customer group "RepeatedShopGroup" should have the authorized modules "bankwire" for shop "shop1"
    And customer group "RepeatedShopGroup" should have all the installed modules authorized for shop "shop2"

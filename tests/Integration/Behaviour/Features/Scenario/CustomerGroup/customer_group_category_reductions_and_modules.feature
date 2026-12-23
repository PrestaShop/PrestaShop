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
      | showPrices              | true          |
      | shopIds                 | shop1         |
    Then customer group "DefaultGroup" should have the following values:
      | categoryReductions    |                       |
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |
    And customer group "DefaultGroup" should have no cached product reductions

  Scenario: The authorized modules are only read for a shop of the group
    When I create a customer group "ReadGroup" with the following details:
      | name[en-US]             | Read group |
      | reduction               | 0          |
      | displayPriceTaxExcluded | false      |
      | showPrices              | true       |
      | shopIds                 | shop1      |
    # Without a shop, the modules are not read
    Then customer group "ReadGroup" should have the following values:
      | authorizedModules | null |

  Scenario: Replace the category reductions of a group
    When I create a customer group "ReductionGroup" with the following details:
      | name[en-US]             | Reduction group |
      | reduction               | 0               |
      | displayPriceTaxExcluded | false           |
      | showPrices              | true            |
      | shopIds                 | shop1           |
    And I update customer group "ReductionGroup" with the following details:
      | categoryReductions | men:15, accessories:20 |
    Then customer group "ReductionGroup" should have the following values:
      | categoryReductions | men:15, accessories:20 |
    And customer group "ReductionGroup" should have access to category "men"
    And customer group "ReductionGroup" should have access to category "accessories"
    And the products of category "men" should have a cached reduction of 15% for customer group "ReductionGroup"
    And the products of category "accessories" should have a cached reduction of 20% for customer group "ReductionGroup"
    When I update customer group "ReductionGroup" with the following details:
      | categoryReductions | accessories:5 |
    Then customer group "ReductionGroup" should have the following values:
      | categoryReductions | accessories:5 |
    And the products of category "accessories" should have a cached reduction of 5% for customer group "ReductionGroup"
    # Updating other fields leaves the category reductions untouched
    When I update customer group "ReductionGroup" with the following details:
      | name[en-US] | Renamed reduction group |
    Then customer group "ReductionGroup" should have the following values:
      | name[en-US]        | Renamed reduction group |
      | categoryReductions | accessories:5           |
    When I update customer group "ReductionGroup" with the following details:
      | categoryReductions |  |
    Then customer group "ReductionGroup" should have the following values:
      | categoryReductions |  |
    And customer group "ReductionGroup" should have no cached product reductions

  Scenario: Invalid category reductions are refused
    When I create a customer group "InvalidReductionGroup" with the following details:
      | name[en-US]             | Invalid reduction group |
      | reduction               | 0                       |
      | displayPriceTaxExcluded | false                   |
      | showPrices              | true                    |
      | shopIds                 | shop1                   |
    And I update customer group "InvalidReductionGroup" with the following details:
      | categoryReductions | men:101 |
    Then I should get an error that the category reduction is invalid
    When I update customer group "InvalidReductionGroup" with the following details:
      | categoryReductions | men:-1 |
    Then I should get an error that the category reduction is invalid
    When I update customer group "InvalidReductionGroup" with the following details:
      | categoryReductions | men:10, men:20 |
    Then I should get an error that the category already has a reduction
    When I update customer group "InvalidReductionGroup" with the following details:
      | categoryReductions | 999999:10 |
    Then I should get an error that the category was not found
    And customer group "InvalidReductionGroup" should have the following values:
      | categoryReductions |  |

  Scenario: Replace the authorized modules of a group
    When I create a customer group "ModuleGroup" with the following details:
      | name[en-US]             | Module group |
      | reduction               | 0            |
      | displayPriceTaxExcluded | false        |
      | showPrices              | true         |
      | shopIds                 | shop1        |
    And I update customer group "ModuleGroup" with the following details:
      | authorizedModulesShop | shop1                |
      | authorizedModules     | ps_emailsubscription |
    Then customer group "ModuleGroup" should have the following values:
      | authorizedModulesShop | shop1                |
      | authorizedModules     | ps_emailsubscription |
    # Updating other fields leaves the authorized modules untouched
    When I update customer group "ModuleGroup" with the following details:
      | showPrices | false |
    Then customer group "ModuleGroup" should have the following values:
      | showPrices            | false                |
      | authorizedModulesShop | shop1                |
      | authorizedModules     | ps_emailsubscription |
    When I update customer group "ModuleGroup" with the following details:
      | authorizedModulesShop | shop1 |
      | authorizedModules     |       |
    Then customer group "ModuleGroup" should have the following values:
      | authorizedModulesShop | shop1 |
      | authorizedModules     |       |

  Scenario: Update every field at once
    When I create a customer group "FullUpdateGroup" with the following details:
      | name[en-US]             | Full update group |
      | reduction               | 0                 |
      | displayPriceTaxExcluded | false             |
      | showPrices              | true              |
      | shopIds                 | shop1             |
    And I update customer group "FullUpdateGroup" with the following details:
      | name[en-US]             | Fully updated group |
      | reduction               | 5                   |
      | displayPriceTaxExcluded | true                |
      | showPrices              | false               |
      | shopIds                 | shop1               |
      | categoryReductions      | men:15, art:10      |
      | authorizedModulesShop   | shop1               |
      | authorizedModules       | bankwire,ps_banner  |
    Then customer group "FullUpdateGroup" should have the following values:
      | name[en-US]             | Fully updated group |
      | reduction               | 5                   |
      | displayPriceTaxExcluded | true                |
      | showPrices              | false               |
      | shopIds                 | shop1               |
      | categoryReductions      | men:15, art:10      |
      | authorizedModulesShop   | shop1               |
      | authorizedModules       | bankwire,ps_banner  |

  Scenario: An invalid update writes nothing
    When I create a customer group "AtomicGroup" with the following details:
      | name[en-US]             | Atomic group |
      | reduction               | 0            |
      | displayPriceTaxExcluded | false        |
      | showPrices              | true         |
      | shopIds                 | shop1        |
    And I update customer group "AtomicGroup" with the following details:
      | name[en-US]           | Renamed atomic group |
      | categoryReductions    | men:15               |
      | authorizedModulesShop | shop1                |
      | authorizedModules     | 999999               |
    Then I should get an error that the module was not found
    And customer group "AtomicGroup" should have the following values:
      | name[en-US]           | Atomic group          |
      | categoryReductions    |                       |
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |

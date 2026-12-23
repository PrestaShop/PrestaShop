# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s customer_group --tags customer-group-multishop
@customer-group-multishop
@restore-all-tables-before-feature
@restore-shops-after-feature
@clear-cache-after-feature
Feature: Customer group in multistore
  PrestaShop allows BO users to associate a customer group with several shops
  and to choose, shop by shop, which modules its members can use in the front office
  As a BO user
  I must be able to manage the shop association and the authorized modules of a customer group per shop

  Background:
    Given groups feature is activated
    And I enable multishop feature
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    And I add a shop group "second_shop_group" with name "Second group" and color "green"
    And I add a shop "shop3" with name "test_shop3" and color "red" for the group "second_shop_group"
    And the module with technical name "bankwire" exists
    And the module with technical name "ps_banner" exists
    And the module with technical name "ps_emailsubscription" exists

  Scenario: The authorized modules are read and replaced for one shop
    When I create a customer group "PerShopGroup" with the following details:
      | name[en-US]             | Per shop group |
      | reduction               | 0              |
      | displayPriceTaxExcluded | false          |
      | showPrices              | true           |
      | shopIds                 | shop1,shop2    |
    Then customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |
    And customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop2                 |
      | authorizedModules     | all installed modules |
    When I update customer group "PerShopGroup" with the following details:
      | authorizedModulesShop | shop2                |
      | authorizedModules     | ps_emailsubscription |
    Then customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop2                |
      | authorizedModules     | ps_emailsubscription |
    And customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |
    # The same update gives the same result, whatever the state before it
    When I update customer group "PerShopGroup" with the following details:
      | authorizedModulesShop | shop2                |
      | authorizedModules     | ps_emailsubscription |
    Then customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop2                |
      | authorizedModules     | ps_emailsubscription |
    # The modules are not read without a shop, nor for a shop the group is not associated to
    And customer group "PerShopGroup" should have the following values:
      | authorizedModules | null |
    And customer group "PerShopGroup" should have the following values:
      | authorizedModulesShop | shop3 |
      | authorizedModules     | null  |

  Scenario: The modules cannot be set for a shop the group is not associated to
    When I create a customer group "NotAssociatedGroup" with the following details:
      | name[en-US]             | Not associated group |
      | reduction               | 0                    |
      | displayPriceTaxExcluded | false                |
      | showPrices              | true                 |
      | shopIds                 | shop1                |
    And I update customer group "NotAssociatedGroup" with the following details:
      | name[en-US]           | Renamed not associated group |
      | authorizedModulesShop | shop3                        |
      | authorizedModules     | bankwire                     |
    Then I should get an error that the customer group is not associated to the shop of the modules
    And customer group "NotAssociatedGroup" should have no authorized modules for shop "shop3"
    And customer group "NotAssociatedGroup" should have the following values:
      | name[en-US] | Not associated group |
    # A shop removed in the same update is not associated anymore either
    When I update customer group "NotAssociatedGroup" with the following details:
      | shopIds               | shop2    |
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    Then I should get an error that the customer group is not associated to the shop of the modules
    And customer group "NotAssociatedGroup" should have the following values:
      | shopIds               | shop1                 |
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |

  Scenario: A shop added to the group authorizes every installed module
    When I create a customer group "AddedShopGroup" with the following details:
      | name[en-US]             | Added shop group |
      | reduction               | 0                |
      | displayPriceTaxExcluded | false            |
      | showPrices              | true             |
      | shopIds                 | shop1            |
    And I update customer group "AddedShopGroup" with the following details:
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    And I update customer group "AddedShopGroup" with the following details:
      | shopIds | shop1,shop3 |
    Then customer group "AddedShopGroup" should have the following values:
      | shopIds               | shop1,shop3           |
      | authorizedModulesShop | shop3                 |
      | authorizedModules     | all installed modules |
    And customer group "AddedShopGroup" should have the following values:
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    # The modules of a shop added in the same update are the ones sent
    When I update customer group "AddedShopGroup" with the following details:
      | shopIds               | shop1,shop2,shop3 |
      | authorizedModulesShop | shop2             |
      | authorizedModules     | ps_banner         |
    Then customer group "AddedShopGroup" should have the following values:
      | authorizedModulesShop | shop2     |
      | authorizedModules     | ps_banner |
    And customer group "AddedShopGroup" should have the following values:
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |

  Scenario: A shop removed from the group loses its authorized modules
    When I create a customer group "RemovedShopGroup" with the following details:
      | name[en-US]             | Removed shop group |
      | reduction               | 0                  |
      | displayPriceTaxExcluded | false              |
      | showPrices              | true               |
      | shopIds                 | shop1,shop2        |
    And I update customer group "RemovedShopGroup" with the following details:
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    And I update customer group "RemovedShopGroup" with the following details:
      | shopIds | shop1 |
    Then customer group "RemovedShopGroup" should have the following values:
      | shopIds               | shop1    |
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    And customer group "RemovedShopGroup" should have no authorized modules for shop "shop2"
    # A shop added back gets every installed module again
    When I update customer group "RemovedShopGroup" with the following details:
      | shopIds | shop1,shop2 |
    Then customer group "RemovedShopGroup" should have the following values:
      | authorizedModulesShop | shop2                 |
      | authorizedModules     | all installed modules |

  Scenario: A default group cannot be removed from the shop using it
    Given the default customer groups for all shops are referenced as "visitors_group", "guests_group" and "customers_group"
    And I create a customer group "ShopDefaultGroup" with the following details:
      | name[en-US]             | Shop default group |
      | reduction               | 0                  |
      | displayPriceTaxExcluded | false              |
      | showPrices              | true               |
      | shopIds                 | shop1,shop2        |
    Given the default customer groups for shop "shop2" are "ShopDefaultGroup", "guests_group" and "customers_group"
    When I update customer group "ShopDefaultGroup" with the following details:
      | name[en-US] | Renamed default group |
      | shopIds     | shop1                 |
    Then I should get an error that a default customer group cannot be removed from its shop
    Given the default customer groups for shop "shop2" are "visitors_group", "ShopDefaultGroup" and "customers_group"
    When I update customer group "ShopDefaultGroup" with the following details:
      | name[en-US] | Renamed default group |
      | shopIds     | shop1                 |
    Then I should get an error that a default customer group cannot be removed from its shop
    Given the default customer groups for shop "shop2" are "visitors_group", "guests_group" and "ShopDefaultGroup"
    When I update customer group "ShopDefaultGroup" with the following details:
      | name[en-US] | Renamed default group |
      | shopIds     | shop1                 |
    Then I should get an error that a default customer group cannot be removed from its shop
    And customer group "ShopDefaultGroup" should have the following values:
      | name[en-US]           | Shop default group    |
      | shopIds               | shop1,shop2           |
      | authorizedModulesShop | shop2                 |
      | authorizedModules     | all installed modules |
    # The other shops do not use it as a default group
    When I update customer group "ShopDefaultGroup" with the following details:
      | shopIds | shop2 |
    Then customer group "ShopDefaultGroup" should have the following values:
      | shopIds | shop2 |

  Scenario: A default group inherited from the shop group cannot be removed from the shop until it is overridden
    Given the default customer groups for all shops are referenced as "visitors_group", "guests_group" and "customers_group"
    And I create a customer group "InheritedDefaultGroup" with the following details:
      | name[en-US]             | Inherited default group |
      | reduction               | 0                       |
      | displayPriceTaxExcluded | false                   |
      | showPrices              | true                    |
      | shopIds                 | shop1,shop3             |
    And the default customer groups for shop group "second_shop_group" are "InheritedDefaultGroup", "guests_group" and "customers_group"
    When I update customer group "InheritedDefaultGroup" with the following details:
      | shopIds | shop1 |
    Then I should get an error that a default customer group cannot be removed from its shop
    And customer group "InheritedDefaultGroup" should have the following values:
      | shopIds | shop1,shop3 |
    Given the default customer groups for shop "shop3" are "visitors_group", "guests_group" and "customers_group"
    When I update customer group "InheritedDefaultGroup" with the following details:
      | shopIds | shop1 |
    Then customer group "InheritedDefaultGroup" should have the following values:
      | shopIds | shop1 |

  Scenario: A shop given twice is associated once
    When I create a customer group "RepeatedShopGroup" with the following details:
      | name[en-US]             | Repeated shop group |
      | reduction               | 0                   |
      | displayPriceTaxExcluded | false               |
      | showPrices              | true                |
      | shopIds                 | shop1,shop1         |
    Then customer group "RepeatedShopGroup" should have the following values:
      | shopIds               | shop1                 |
      | authorizedModulesShop | shop1                 |
      | authorizedModules     | all installed modules |
    When I update customer group "RepeatedShopGroup" with the following details:
      | authorizedModulesShop | shop1    |
      | authorizedModules     | bankwire |
    And I update customer group "RepeatedShopGroup" with the following details:
      | shopIds | shop1,shop2,shop2 |
    Then customer group "RepeatedShopGroup" should have the following values:
      | shopIds               | shop1,shop2 |
      | authorizedModulesShop | shop1       |
      | authorizedModules     | bankwire    |
    And customer group "RepeatedShopGroup" should have the following values:
      | authorizedModulesShop | shop2                 |
      | authorizedModules     | all installed modules |

  Scenario: An employee cannot add a shop they have no access to, and keeps the shops hidden from them
    Given I am logged in as "test@prestashop.com" employee
    And I create a customer group "EmployeeAccessGroup" with the following details:
      | name[en-US]             | Employee access group |
      | reduction               | 0                     |
      | displayPriceTaxExcluded | false                 |
      | showPrices              | true                  |
      | shopIds                 | shop1,shop2           |
    And I Add new employee "shop1Logistician" to shop "shop1" with the following details:
      | First name         | Shop                             |
      | Last name          | Logistician                      |
      | Email address      | customer.group.shop1@example.com |
      | Password           | secretpassword                   |
      | Default page       | Products                         |
      | Language           | English (English)                |
      | Active             | true                             |
      | Permission profile | Logistician                      |
    And I am logged in as "customer.group.shop1@example.com" employee
    # shop2 is not shown to the employee, removing it from the command keeps it
    When I update customer group "EmployeeAccessGroup" with the following details:
      | shopIds | shop1 |
    Then customer group "EmployeeAccessGroup" should have the following values:
      | shopIds | shop1,shop2 |
    When I update customer group "EmployeeAccessGroup" with the following details:
      | shopIds | shop1,shop3 |
    Then I should get an error that the employee has no access to the shop
    And customer group "EmployeeAccessGroup" should have the following values:
      | shopIds | shop1,shop2 |
    # A shop already associated is refused too, the command still targets it
    When I update customer group "EmployeeAccessGroup" with the following details:
      | shopIds | shop1,shop2 |
    Then I should get an error that the employee has no access to the shop
    When I create a customer group "UnauthorizedShopGroup" with the following details:
      | name[en-US]             | Unauthorized shop group |
      | reduction               | 0                       |
      | displayPriceTaxExcluded | false                   |
      | showPrices              | true                    |
      | shopIds                 | shop3                   |
    Then I should get an error that the employee has no access to the shop

  Scenario: A super admin can remove every shop
    Given I am logged in as "test@prestashop.com" employee
    And I create a customer group "SuperAdminGroup" with the following details:
      | name[en-US]             | Super admin group |
      | reduction               | 0                 |
      | displayPriceTaxExcluded | false             |
      | showPrices              | true              |
      | shopIds                 | shop1,shop2       |
    And I Add new employee "shop1SuperAdmin" to shop "shop1" with the following details:
      | First name         | Shop                             |
      | Last name          | Super admin                      |
      | Email address      | customer.group.admin@example.com |
      | Password           | secretpassword                   |
      | Default page       | Dashboard                        |
      | Language           | English (English)                |
      | Active             | true                             |
      | Permission profile | SuperAdmin                       |
    And I am logged in as "customer.group.admin@example.com" employee
    When I update customer group "SuperAdminGroup" with the following details:
      | shopIds | shop1 |
    Then customer group "SuperAdminGroup" should have the following values:
      | shopIds | shop1 |

  Scenario: Without an employee the shops of the command are the final association
    Given I am not logged in as an employee
    When I create a customer group "ApiShopsGroup" with the following details:
      | name[en-US]             | Api shops group |
      | reduction               | 0               |
      | displayPriceTaxExcluded | false           |
      | showPrices              | true            |
      | shopIds                 | shop1,shop2     |
    And I update customer group "ApiShopsGroup" with the following details:
      | shopIds | shop2 |
    Then customer group "ApiShopsGroup" should have the following values:
      | shopIds | shop2 |

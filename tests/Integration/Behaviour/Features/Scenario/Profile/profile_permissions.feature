# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s profile --tags profile-permissions
@profile-permissions
@restore-all-tables-before-feature
Feature: Manage profile permissions from BO
  As a BO user
  I need to be able to edit profile permissions

  Background:
    Given profile super_admin with default name "SuperAdmin" exists
    Given profile logistician with default name "Logistician" exists
    Given profile translator with default name "Translator" exists
    Given profile salesman with default name "Salesman" exists

  Scenario: I can get profile tab permissions for profiles
    Then profile super_admin should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     | create,read,update,delete |
      | tab  | AdminCategories   | create,read,update,delete |
      | tab  | AdminOrders       | create,read,update,delete |
      | tab  | AdminDeliverySlip | create,read,update,delete |
      | tab  | AdminTranslations | create,read,update,delete |
      | tab  | AdminCarts        | create,read,update,delete |
    And profile logistician should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     | create,read,update,delete |
      | tab  | AdminCategories   | create,read,update,delete |
      | tab  | AdminOrders       | create,read,update,delete |
      | tab  | AdminDeliverySlip | create,read,update,delete |
      | tab  | AdminTranslations |                           |
      | tab  | AdminCarts        |                           |
    And profile translator should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     | create,read,update,delete |
      | tab  | AdminCategories   | create,read,update,delete |
      | tab  | AdminOrders       |                           |
      | tab  | AdminDeliverySlip |                           |
      | tab  | AdminTranslations | create,read,update,delete |
      | tab  | AdminCarts        |                           |
    And profile salesman should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     | create,read,update,delete |
      | tab  | AdminCategories   | create,read,update,delete |
      | tab  | AdminOrders       | create,read,update,delete |
      | tab  | AdminDeliverySlip |                           |
      | tab  | AdminTranslations |                           |
      | tab  | AdminCarts        | create,read,update,delete |

  Scenario: I can update the tab permissions of a profile
    When I update the permissions of profile "translator" with:
      | type | name          | permissions          |
      | tab  | AdminProducts | create,update,delete |
    Then profile translator should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     | create,update,delete      |
      | tab  | AdminCategories   | create,read,update,delete |
      | tab  | AdminOrders       |                           |
      | tab  | AdminTranslations | create,read,update,delete |
    # The other profiles are unchanged
    And profile logistician should have the following permissions:
      | type | name          | permissions               |
      | tab  | AdminProducts | create,read,update,delete |
    # A row without any permission removes all of them, several rows are saved at once
    When I update the permissions of profile "translator" with:
      | type | name            | permissions |
      | tab  | AdminProducts   |             |
      | tab  | AdminOrders     | read        |
      | tab  | AdminCategories | create,read |
    Then profile translator should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminProducts     |                           |
      | tab  | AdminCategories   | create,read               |
      | tab  | AdminOrders       | read                      |
      | tab  | AdminTranslations | create,read,update,delete |
    When I update the permissions of profile "translator" with:
      | type | name            | permissions               |
      | tab  | AdminProducts   | create,read,update,delete |
      | tab  | AdminOrders     |                           |
      | tab  | AdminCategories | create,read,update,delete |
    Then profile translator should have the following permissions:
      | type | name            | permissions               |
      | tab  | AdminProducts   | create,read,update,delete |
      | tab  | AdminCategories | create,read,update,delete |
      | tab  | AdminOrders     |                           |

  Scenario: A child tab can be allowed without its parent, and the reverse
    When I update the permissions of profile "logistician" with:
      | type | name              | permissions |
      | tab  | AdminTranslations | read        |
      | tab  | AdminParentOrders |             |
    Then profile logistician should have the following permissions:
      | type | name               | permissions               |
      | tab  | AdminInternational |                           |
      | tab  | AdminTranslations  | read                      |
      | tab  | AdminParentOrders  |                           |
      | tab  | AdminOrders        | create,read,update,delete |
    When I update the permissions of profile "logistician" with:
      | type | name              | permissions               |
      | tab  | AdminTranslations |                           |
      | tab  | AdminParentOrders | create,read,update,delete |

  Scenario: I can get profile module permissions for profiles
    Then profile super_admin should have the following permissions:
      | type   | name      | permissions        |
      | module | ps_banner | read,update,delete |
      | module | bankwire  | read,update,delete |
    Then profile logistician should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner |             |
      | module | bankwire  |             |
    Then profile translator should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner |             |
      | module | bankwire  |             |
    Then profile salesman should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner |             |
      | module | bankwire  |             |

  Scenario: I can update the module permissions of a profile
    When I update the permissions of profile "logistician" with:
      | type   | name      | permissions        |
      | module | ps_banner | read,update,delete |
    Then profile logistician should have the following permissions:
      | type   | name      | permissions        |
      | module | ps_banner | read,update,delete |
      | module | bankwire  |                    |
    And profile translator should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner |             |
    When I update the permissions of profile "logistician" with:
      | type   | name      | permissions |
      | module | ps_banner | update      |
    Then profile logistician should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner | update      |
    When I update the permissions of profile "logistician" with:
      | type   | name      | permissions |
      | module | ps_banner |             |
    Then profile logistician should have the following permissions:
      | type   | name      | permissions |
      | module | ps_banner |             |
      | module | bankwire  |             |

  Scenario: I can update the tab and module permissions at once
    When I update the permissions of profile "salesman" with:
      | type   | name              | permissions |
      | tab    | AdminTranslations | read,update |
      | module | bankwire          | read        |
    Then profile salesman should have the following permissions:
      | type   | name              | permissions               |
      | tab    | AdminTranslations | read,update               |
      | tab    | AdminOrders       | create,read,update,delete |
      | module | bankwire          | read                      |
      | module | ps_banner         |                           |
    When I update the permissions of profile "salesman" with:
      | type   | name              | permissions |
      | tab    | AdminTranslations |             |
      | module | bankwire          |             |

  Scenario: The permissions that cannot be configured are left unchanged
    Given profile logistician has the hidden role "ROLE_MOD_MODULE_PS_BANNER_CREATE"
    And profile logistician has the hidden role "ROLE_MOD_TAB_ADMINQUICKACCESSES_READ"
    Then the permissions of profile logistician should not contain tab AdminQuickAccesses
    When I update the permissions of profile "logistician" with:
      | type   | name        | permissions |
      | tab    | AdminOrders | read        |
      | module | ps_banner   |             |
    Then profile logistician should still have the hidden role "ROLE_MOD_MODULE_PS_BANNER_CREATE"
    And profile logistician should still have the hidden role "ROLE_MOD_TAB_ADMINQUICKACCESSES_READ"
    When I update the permissions of profile "logistician" with:
      | type | name        | permissions               |
      | tab  | AdminOrders | create,read,update,delete |

  Scenario: The super admin always has every permission
    Then the permissions of profile "super_admin" should be the super admin ones
    And the permissions of profile "salesman" should not be the super admin ones
    When I update the permissions of profile "super_admin" with:
      | type | name          | permissions |
      | tab  | AdminProducts |             |
    Then I should get an error that the permissions of the super admin cannot be updated
    And profile super_admin should have the following permissions:
      | type | name          | permissions               |
      | tab  | AdminProducts | create,read,update,delete |

  Scenario: Nothing is saved when one of the rows is refused
    When I update the permissions of profile "translator" with:
      | type | name             | permissions |
      | tab  | AdminOrders      | read        |
      | tab  | AdminNotExisting | read        |
    Then I should get an error that the tab was not found
    When I update the permissions of profile "translator" with:
      | type | name               | permissions |
      | tab  | AdminOrders        | read        |
      | tab  | AdminQuickAccesses | read        |
    Then I should get an error that the tab was not found
    When I update the permissions of profile "translator" with:
      | type   | name         | permissions |
      | tab    | AdminOrders  | read        |
      | module | not_existing | read        |
    Then I should get an error that the module was not found
    When I update the permissions of profile "translator" with:
      | type | name        | permissions |
      | tab  | AdminOrders | read        |
      | tab  | AdminOrders | create      |
    Then I should get an error that a tab is provided more than once
    When I update the permissions of profile "translator" with:
      | type   | name        | permissions |
      | tab    | AdminOrders | read        |
      | module | ps_banner   | read        |
      | module | ps_banner   | update      |
    Then I should get an error that a module is provided more than once
    And profile translator should have the following permissions:
      | type | name        | permissions |
      | tab  | AdminOrders |             |

  Scenario: The profile must exist
    Given profile unknown does not exist
    When I request the permissions of profile unknown
    Then I should get an error that the profile was not found
    When I update the permissions of profile "unknown" with:
      | type | name        | permissions |
      | tab  | AdminOrders | read        |
    Then I should get an error that the profile was not found

  Scenario: An employee can only change the permissions they have
    Given shop "shop1" with name "test_shop" exists
    And I am logged in as "test@prestashop.com" employee
    # The default page of an employee must be accessible
    And I update the permissions of profile "salesman" with:
      | type | name           | permissions |
      | tab  | AdminDashboard | read        |
    And I Add new employee "salesman_employee" to shop "shop1" with the following details:
      | First name         | Sales                   |
      | Last name          | Man                     |
      | Email address      | salesman@prestashop.com |
      | Password           | secretpassword          |
      | Default page       | Dashboard               |
      | Language           | English (English)       |
      | Active             | true                    |
      | Permission profile | Salesman                |
    When I am logged in as "salesman@prestashop.com" employee
    And I update the permissions of profile "translator" with:
      | type | name        | permissions |
      | tab  | AdminOrders | read        |
    Then I should get an error that I cannot update permissions
    # Without an employee, e.g. with the Admin API, the access is not checked by the command
    Given I am not logged in as an employee
    And I update the permissions of profile "salesman" with:
      | type | name        | permissions |
      | tab  | AdminAccess | update      |
    And I am logged in as "salesman@prestashop.com" employee
    When I update the permissions of profile "translator" with:
      | type | name        | permissions |
      | tab  | AdminOrders | read        |
    Then profile translator should have the following permissions:
      | type | name        | permissions |
      | tab  | AdminOrders | read        |
    # Neither grant nor remove a permission that the employee does not have
    When I update the permissions of profile "translator" with:
      | type | name              | permissions |
      | tab  | AdminOrders       |             |
      | tab  | AdminDeliverySlip | read        |
    Then I should get an error that I do not have the permissions I change
    When I update the permissions of profile "translator" with:
      | type | name              | permissions |
      | tab  | AdminTranslations |             |
    Then I should get an error that I do not have the permissions I change
    When I update the permissions of profile "translator" with:
      | type   | name      | permissions |
      | module | ps_banner | read        |
    Then I should get an error that I do not have the permissions I change
    And profile translator should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminOrders       | read                      |
      | tab  | AdminDeliverySlip |                           |
      | tab  | AdminTranslations | create,read,update,delete |
    # A permission that does not change is not checked
    When I update the permissions of profile "translator" with:
      | type | name              | permissions               |
      | tab  | AdminOrders       |                           |
      | tab  | AdminTranslations | create,read,update,delete |
    Then profile translator should have the following permissions:
      | type | name              | permissions               |
      | tab  | AdminOrders       |                           |
      | tab  | AdminTranslations | create,read,update,delete |

# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s profile --tags profile-permissions
@profile-permissions
@restore-all-tables-before-feature
Feature: Manage profile permissions from BO
  As a BO user
  I need to be able to edit profilepermissions

  Background:
    Given profile super_admin with default name "SuperAdmin" exists
    Given profile logistician with default name "Logistician" exists
    Given profile translator with default name "Translator" exists
    Given profile salesman with default name "Salesman" exists

  Scenario: I can get profile tab permissions for profiles
    Then profile super_admin should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        | view,add,edit,delete |
    And profile logistician should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations |                      |
      | AdminCarts        |                      |
    And profile translator should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       |                      |
      | AdminDeliverySlip |                      |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        |                      |
    And profile salesman should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip |                      |
      | AdminTranslations |                      |
      | AdminCarts        | view,add,edit,delete |

  Scenario: I can edit tab permission for a profile
    When I disable view permission for tab AdminProducts for profile translator
    Then profile translator should have the following permissions for tabs:
      | AdminProducts     | add,edit,delete      |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       |                      |
      | AdminDeliverySlip |                      |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        |                      |
    When I disable add permission for tab AdminProducts for profile translator
    And I disable edit permission for tab AdminProducts for profile translator
    And I disable delete permission for tab AdminProducts for profile translator
    Then profile translator should have the following permissions for tabs:
      | AdminProducts     |                      |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       |                      |
      | AdminDeliverySlip |                      |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        |                      |
    When I enable view permission for tab AdminProducts for profile translator
    And I enable add permission for tab AdminProducts for profile translator
    And I enable edit permission for tab AdminProducts for profile translator
    And I enable delete permission for tab AdminProducts for profile translator
    Then profile translator should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       |                      |
      | AdminDeliverySlip |                      |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        |                      |
    When I disable all permission for tab AdminOrders for profile logistician
    Then profile logistician should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       |                      |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations |                      |
      | AdminCarts        |                      |
    When I enable all permission for tab AdminOrders for profile logistician
    Then profile logistician should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations |                      |
      | AdminCarts        |                      |
    # SuperAdmin role has all permissions hard coded even if you try to disable them
    When I disable view permission for tab AdminProducts for profile super_admin
    Then profile super_admin should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        | view,add,edit,delete |
    When I disable all permission for tab AdminProducts for profile super_admin
    Then profile super_admin should have the following permissions for tabs:
      | AdminProducts     | view,add,edit,delete |
      | AdminCategories   | view,add,edit,delete |
      | AdminOrders       | view,add,edit,delete |
      | AdminDeliverySlip | view,add,edit,delete |
      | AdminTranslations | view,add,edit,delete |
      | AdminCarts        | view,add,edit,delete |

  Scenario: I can get profile module permissions for profiles
    Then profile super_admin should have the following permissions for modules:
      | ps_banner | view,configure,uninstall |
      | bankwire  | view,configure,uninstall |
    Then profile logistician should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |
    Then profile translator should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |
    Then profile salesman should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |

  Scenario: I can edit module permission for a profile
    When I enable view permission for module ps_banner for profile logistician
    And I enable configure permission for module ps_banner for profile logistician
    And I enable uninstall permission for module ps_banner for profile logistician
    Then profile logistician should have the following permissions for modules:
      | ps_banner | view,configure,uninstall |
      | bankwire  |                          |
    When I disable view permission for module ps_banner for profile logistician
    And I disable configure permission for module ps_banner for profile logistician
    And I disable uninstall permission for module ps_banner for profile logistician
    Then profile logistician should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |
    # SuperAdmin role has all permissions hard coded even if you try to disable them
    When I disable view permission for module ps_banner for profile super_admin
    And I disable configure permission for module ps_banner for profile super_admin
    And I disable uninstall permission for module ps_banner for profile super_admin
    Then profile super_admin should have the following permissions for modules:
      | ps_banner | view,configure,uninstall |
      | bankwire  | view,configure,uninstall |

  Scenario: The permissions configuration is computed for the profile of the query
    Then the permissions configuration for profile super_admin should allow editing permissions
    And the permissions configuration for profile salesman should not allow editing permissions
    And profile logistician should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |

  Scenario: I cannot read or edit the permissions of a profile that does not exist
    When I try to enable view permission for tab AdminProducts for unknown profile 99999
    Then I should get an error that the profile of the permissions was not found
    When I try to enable view permission for module ps_banner for unknown profile 99999
    Then I should get an error that the profile of the permissions was not found
    And no permission should be stored for unknown profile 99999
    When I try to get the permissions configuration for unknown profile 99999
    Then I should get an error that the profile of the permissions was not found

  Scenario: I cannot edit the permissions of a module that does not exist
    When I try to enable view permission for unknown module 99999 for profile translator
    Then I should get an error that the module of the permissions was not found
    When I try to enable view permission for unknown module 0 for profile translator
    Then I should get an error that the module of the permissions was not found

  Scenario: I can edit the permissions of all the modules at once
    When I enable view permission for all modules for profile translator
    Then profile translator should have the following permissions for modules:
      | ps_banner | view |
      | bankwire  | view |
    When I disable view permission for all modules for profile translator
    Then profile translator should have the following permissions for modules:
      | ps_banner |  |
      | bankwire  |  |

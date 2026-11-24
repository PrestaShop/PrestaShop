# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s business_entity --tags business-entity-management
@restore-all-tables-before-feature
@business-entity-management
Feature: Manage business entities
  In order to manage B2B entities
  As a BO user
  I need to be able to add, view, list and edit business entities

  Scenario: Add a new business entity with billing address used as shipping address
    Given there is a business entity with the following details:
      | name                         | Test Business Entity |
      | legal_name                   | Test Legal Name      |
      | external_ref                 | EXT-001              |
      | delivery_authorized          | 1                    |
      | status                       | active               |
      | billing_as_shipping          | 1                    |
    And the business entity has the following billing addresses:
      | alias   | address1      | city  | postcode | country_id | is_default |
      | Billing | 123 Main St   | Paris | 75001    | 8          | 1          |
    When I add the business entity
    Then the business entity should be successfully created
    And the business entity "Test Business Entity" should exist in the database
    And the business entity "Test Business Entity" should have 1 address
    And the address with alias "Billing" for business entity "Test Business Entity" should have type "both" and be default

  Scenario: Add a new business entity with separate billing and shipping addresses
    Given there is a business entity with the following details:
      | name                         | Separate Addresses Entity |
      | legal_name                   | Separate Legal Name       |
      | external_ref                 | EXT-002                   |
      | delivery_authorized          | 1                         |
      | status                       | active                    |
      | billing_as_shipping          | 0                         |
    And the business entity has the following billing addresses:
      | alias   | address1      | city  | postcode | country_id | is_default |
      | Billing | 456 Invoice St| Lyon  | 69001    | 8          | 1          |
    And the business entity has the following shipping addresses:
      | alias    | address1       | city      | postcode | country_id | is_default | phone      | phone_mobile |
      | Shipping | 789 Delivery Rd| Marseille | 13001    | 8          | 1          | 0499887766 | 0655443322   |
    When I add the business entity
    Then the business entity should be successfully created
    And the business entity "Separate Addresses Entity" should exist in the database
    And the business entity "Separate Addresses Entity" should have 2 addresses
    And the address with alias "Billing" for business entity "Separate Addresses Entity" should have type "invoice"
    And the address with alias "Shipping" for business entity "Separate Addresses Entity" should have type "delivery"
    And the address with alias "Shipping" for business entity "Separate Addresses Entity" should have phone "0499887766" and mobile phone "0655443322"

  Scenario: Add a new business entity with a non-default customer group and shop
    Given there is a business entity with the following details:
      | name                         | Non Default Scope Entity |
      | legal_name                   | Non Default Legal        |
      | external_ref                 | EXT-003                  |
      | delivery_authorized          | 1                        |
      | status                       | active                   |
      | billing_as_shipping          | 1                        |
      | shop_id                      | 1                        |
      | customer_group_id            | 1                        |
    And the business entity has the following billing addresses:
      | alias   | address1      | city     | postcode | country_id | is_default |
      | Billing | 1 Scope Rd    | Toulouse | 31000    | 8          | 1          |
    When I add the business entity
    Then the business entity should be successfully created
    And the business entity "Non Default Scope Entity" should exist in the database
    And the business entity "Non Default Scope Entity" should belong to customer group 1
    And the business entity "Non Default Scope Entity" should be attached to shop 1

  Scenario: Add a new business entity with phone numbers on the billing address
    Given there is a business entity with the following details:
      | name                         | Phone Entity     |
      | legal_name                   | Phone Legal Name |
      | external_ref                 | EXT-004          |
      | delivery_authorized          | 1                |
      | status                       | active           |
      | billing_as_shipping          | 1                |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default | phone      | phone_mobile |
      | Billing | 12 Phone St | Paris | 75001    | 8          | 1          | 0102030405 | 0611223344   |
    When I add the business entity
    Then the business entity should be successfully created
    And the business entity "Phone Entity" should exist in the database
    And the address with alias "Billing" for business entity "Phone Entity" should have phone "0102030405" and mobile phone "0611223344"

  Scenario: View a business entity splits its addresses into billing and shipping and resolves the country
    Given there is a business entity with the following details:
      | name                | Viewable Entity      |
      | legal_name          | Viewable Legal Name  |
      | external_ref        | EXT-006              |
      | delivery_authorized | 1                    |
      | status              | active               |
      | billing_as_shipping | 0                    |
    And the business entity has the following billing addresses:
      | alias   | address1       | city  | postcode | country_id | is_default |
      | Billing | 456 Invoice St | Lyon  | 69001    | 8          | 1          |
    And the business entity has the following shipping addresses:
      | alias    | address1        | city      | postcode | country_id | is_default |
      | Shipping | 789 Delivery Rd | Marseille | 13001    | 8          | 1          |
    When I add the business entity
    Then the business entity "Viewable Entity" should have the following view properties:
      | name                | Viewable Entity     |
      | legal_name          | Viewable Legal Name |
      | status              | active              |
      | addresses_count     | 2                   |
      | customer_group_name | Customer            |
    And the business entity "Viewable Entity" should have created and updated timestamps
    And the business entity "Viewable Entity" should have 1 billing address
    And the business entity "Viewable Entity" should have 1 shipping address
    And the business entity "Viewable Entity" "invoice" address "Billing" formatted address should contain "France"
    And the business entity "Viewable Entity" "invoice" address "Billing" formatted address should contain "Lyon"
    And the business entity "Viewable Entity" "invoice" address "Billing" formatted address should not contain "business-entity"
    And the business entity "Viewable Entity" "delivery" address "Shipping" formatted address should contain "Marseille"
    And the business entity "Viewable Entity" "delivery" address "Shipping" formatted address should not contain "business-entity"

  Scenario: A billing address also used for shipping is counted once in the summary
    Given there is a business entity with the following details:
      | name                | Shared Address Entity |
      | legal_name          | Shared Legal Name     |
      | external_ref        | EXT-005               |
      | delivery_authorized | 1                     |
      | status              | active                |
      | billing_as_shipping | 1                     |
    And the business entity has the following billing addresses:
      | alias   | address1     | city  | postcode | country_id | is_default |
      | Billing | 1 Shared St  | Paris | 75001    | 8          | 1          |
    When I add the business entity
    Then the business entity "Shared Address Entity" should have 1 billing address
    And the business entity "Shared Address Entity" should have 1 shipping address
    And the business entity "Shared Address Entity" should have the following view properties:
      | addresses_count | 1 |

  Scenario: A soft-deleted address is no longer exposed by the business entity view
    Given there is a business entity with the following details:
      | name                | Deleted Address Entity |
      | legal_name          | Deleted Legal Name     |
      | external_ref        | EXT-007                |
      | delivery_authorized | 1                      |
      | status              | active                 |
      | billing_as_shipping | 0                      |
    And the business entity has the following billing addresses:
      | alias    | address1      | city | postcode | country_id | is_default |
      | Billing  | 1 Kept St     | Lyon | 69001    | 8          | 1          |
      | Obsolete | 2 Obsolete St | Lyon | 69002    | 8          | 0          |
    And the business entity has the following shipping addresses:
      | alias    | address1        | city      | postcode | country_id | is_default |
      | Shipping | 789 Delivery Rd | Marseille | 13001    | 8          | 1          |
    When I add the business entity
    And the address with alias "Obsolete" for business entity "Deleted Address Entity" is soft deleted
    Then the business entity "Deleted Address Entity" should have 1 billing address
    And the business entity "Deleted Address Entity" should have 1 shipping address
    And the business entity "Deleted Address Entity" should have the following view properties:
      | addresses_count | 2 |

  Scenario: The default address is listed first whatever the creation order
    Given there is a business entity with the following details:
      | name                | Ordered Address Entity |
      | legal_name          | Ordered Legal Name     |
      | external_ref        | EXT-008                |
      | delivery_authorized | 1                      |
      | status              | active                 |
      | billing_as_shipping | 0                      |
    And the business entity has the following billing addresses:
      | alias     | address1       | city | postcode | country_id | is_default |
      | Secondary | 1 Secondary St | Lyon | 69001    | 8          | 0          |
      | Main      | 2 Main St      | Lyon | 69002    | 8          | 1          |
    And the business entity has the following shipping addresses:
      | alias    | address1        | city      | postcode | country_id | is_default |
      | Shipping | 789 Delivery Rd | Marseille | 13001    | 8          | 1          |
    When I add the business entity
    Then the business entity "Ordered Address Entity" should have 2 billing addresses
    And the first "invoice" address of business entity "Ordered Address Entity" should be "Main"

  Scenario: Viewing a business entity that does not exist raises a not found error
    When I view the business entity with id 999999
    Then I should get an error that the business entity was not found

  Scenario: The summary counts the b2b customers linked to the business entity
    Given there is a business entity named "Linked Entity" with status "active"
    And the business entity "Linked Entity" is linked to 2 b2b customers
    Then the business entity "Linked Entity" should have the following view properties:
      | linked_customers_count | 2 |

  Scenario: The pending count reflects only business entities awaiting validation
    Given there is a business entity named "Pending Alpha" with status "pending"
    And there is a business entity named "Pending Beta" with status "pending"
    And there is a business entity named "Active Gamma" with status "active"
    Then the pending business entities count should be 2

  Scenario: Edit the general information of a business entity
    Given there is a business entity with the following details:
      | name                | Editable Entity |
      | legal_name          | Editable Legal  |
      | external_ref        | EXT-010         |
      | delivery_authorized | 0               |
      | status              | pending         |
      | billing_as_shipping | 1               |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Edit St | Paris | 75001    | 8          | 1          |
    When I add the business entity
    And the business entity "Editable Entity" was last updated an hour ago
    And I edit the business entity "Editable Entity" with the following details:
      | name                | Edited Entity |
      | legal_name          | Edited Legal  |
      | external_ref        | EXT-010-B     |
      | delivery_authorized | 1             |
      | status              | active        |
      | customer_group_id   | 1             |
    Then the business entity "Edited Entity" should have the following details:
      | legal_name          | Edited Legal |
      | external_ref        | EXT-010-B    |
      | delivery_authorized | 1            |
      | status              | active       |
      | customer_group_id   | 1            |
    And the business entity "Edited Entity" should have 1 address
    And the business entity "Edited Entity" should have a refreshed updated_at
    And the business entity "Edited Entity" should be editable with the following details:
      | legal_name          | Edited Legal |
      | external_ref        | EXT-010-B    |
      | delivery_authorized | 1            |
      | status              | active       |
      | customer_group_id   | 1            |

  Scenario: Editing only one field leaves every other field untouched
    Given there is a business entity with the following details:
      | name                | Partial Entity |
      | legal_name          | Partial Legal  |
      | external_ref        | EXT-011        |
      | delivery_authorized | 1              |
      | status              | pending        |
      | billing_as_shipping | 1              |
    And the business entity has the following billing addresses:
      | alias   | address1     | city  | postcode | country_id | is_default |
      | Billing | 1 Partial St | Paris | 75001    | 8          | 1          |
    When I add the business entity
    And I edit the business entity "Partial Entity" with the following details:
      | status | active |
    Then the business entity "Partial Entity" should have the following details:
      | legal_name          | Partial Legal |
      | external_ref        | EXT-011       |
      | delivery_authorized | 1             |
      | status              | active        |

  Scenario: Turning delivery authorization off with the word false
    Given there is a business entity with the following details:
      | name                | Switchable Entity |
      | legal_name          | Switchable Legal  |
      | external_ref        | EXT-013           |
      | delivery_authorized | 1                 |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1        | city  | postcode | country_id | is_default |
      | Billing | 1 Switchable St | Paris | 75001    | 8          | 1          |
    When I add the business entity
    And I edit the business entity "Switchable Entity" with the following details:
      | delivery_authorized | false |
    # Written with "false" on the way in and "0" on the way out on purpose: a naive (bool) cast
    # reads "false" as TRUE, so a symmetric table would expect true and pass without testing
    # anything. "0" is falsy under either cast, so only a correct input cast makes this pass.
    Then the business entity "Switchable Entity" should have the following details:
      | delivery_authorized | 0                |
      | legal_name          | Switchable Legal |
      | status              | active           |

  Scenario: Clearing the external reference of a business entity
    Given there is a business entity with the following details:
      | name                | Clearable Entity |
      | legal_name          | Clearable Legal  |
      | external_ref        | EXT-012          |
      | delivery_authorized | 1                |
      | status              | active           |
      | billing_as_shipping | 1                |
    And the business entity has the following billing addresses:
      | alias   | address1       | city  | postcode | country_id | is_default |
      | Billing | 1 Clearable St | Paris | 75001    | 8          | 1          |
    When I add the business entity
    And I edit the business entity "Clearable Entity" with the following details:
      | external_ref |  |
    Then the business entity "Clearable Entity" should have the following details:
      | external_ref        |                 |
      | legal_name          | Clearable Legal |
      | delivery_authorized | 1               |
      | status              | active          |
    And the business entity "Clearable Entity" should be editable with the following details:
      | external_ref |  |

  Scenario: Editing a business entity that does not exist raises a not found error
    When I edit the business entity with id 999999
    Then I should get an error that the business entity was not found

  Scenario: Changing only the status refreshes updated_at and leaves every other field untouched
    Given there is a business entity with the following details:
      | name                | Narrow Change Corp |
      | legal_name          | Narrow Change SA   |
      | external_ref        | EXT-020            |
      | delivery_authorized | 1                  |
      | status              | pending            |
      | billing_as_shipping | 1                  |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Narrow St | Paris | 75001    | 8          | 1          |
    When I add the business entity
    And the business entity "Narrow Change Corp" was last updated an hour ago
    And I edit the business entity "Narrow Change Corp" with the following details:
      | status | rejected |
    Then the business entity "Narrow Change Corp" should have the following details:
      | name                | Narrow Change Corp |
      | legal_name          | Narrow Change SA   |
      | external_ref        | EXT-020            |
      | delivery_authorized | 1                  |
      | status              | rejected           |
    And the business entity "Narrow Change Corp" should have a refreshed updated_at

  Scenario: Delete a business entity
    Given there is a business entity named "Deletable Corp" with status "active"
    When I delete the business entity "Deletable Corp"
    Then the business entity "Deletable Corp" should be soft deleted
    And the business entity "Deletable Corp" should no longer be returned by the repository

  Scenario: Bulk delete business entities leaves non-selected entities untouched
    Given there is a business entity named "Bulk One" with status "active"
    And there is a business entity named "Bulk Two" with status "active"
    And there is a business entity named "Bulk Keep" with status "active"
    When I bulk delete the business entities "Bulk One, Bulk Two"
    Then the business entity "Bulk One" should be soft deleted
    And the business entity "Bulk One" should no longer be returned by the repository
    And the business entity "Bulk Two" should be soft deleted
    And the business entity "Bulk Two" should no longer be returned by the repository
    And the business entity "Bulk Keep" should not be deleted

  Scenario: Bulk deleting an empty selection does nothing and raises no error
    Given there is a business entity named "Untouched Corp" with status "active"
    When I bulk delete an empty selection of business entities
    Then the business entity "Untouched Corp" should not be deleted

  Scenario: Bulk deleting a selection that contains an unknown id reports the failure
    When I bulk delete the business entities with ids "999999"
    Then I should get a bulk delete error reporting 1 failure

  Scenario: Deleting a business entity that does not exist raises a not found error
    When I delete the business entity with id 999999
    Then I should get an error that the business entity was not found

  Scenario: Add a business entity carrying several business identifiers
    Given there is a business entity with the following details:
      | name                | Identified Entity |
      | legal_name          | Identified SAS    |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Main St   | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value          |
      | VAT number | FR12345678901  |
      | SIRET      | 12345678900012 |
    When I add the business entity
    Then the business entity should be successfully created
    And the business entity "Identified Entity" should carry the following business identifiers:
      | label      | value          |
      | VAT number | FR12345678901  |
      | SIRET      | 12345678900012 |

  Scenario: A business entity cannot be created without a business identifier
    Given there is a business entity with the following details:
      | name                | Unidentified Entity |
      | legal_name          | Unidentified SAS    |
      | status              | active              |
      | billing_as_shipping | 1                   |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Main St   | Paris | 75001    | 8          | 1          |
    And the business entity has no business identifier
    When I add the business entity
    Then I should get an error that a business identifier is missing
    And the business entity "Unidentified Entity" should not exist in the database

  Scenario: The same business identifier cannot be added twice to a business entity
    Given there is a business entity with the following details:
      | name                | Twice Entity |
      | legal_name          | Twice SAS    |
      | status              | active       |
      | billing_as_shipping | 1            |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Main St   | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR11111111111 |
      | VAT number | FR22222222222 |
    When I add the business entity
    Then I should get an error that the same business identifier was added twice
    And the business entity "Twice Entity" should not exist in the database

  Scenario: Editing the business identifiers adds, updates and removes them in one go
    Given there is a business entity with the following details:
      | name                | Reconciled Entity |
      | legal_name          | Reconciled SAS    |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Main St   | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value          |
      | VAT number | FR11111111111  |
      | SIRET      | 12345678900012 |
    And I add the business entity
    When I edit the business identifiers of the business entity "Reconciled Entity" with:
      | label      | value         |
      | VAT number | FR22222222222 |
      | DUNS       | 12-345-6789   |
    Then the business entity "Reconciled Entity" should carry the following business identifiers:
      | label      | value         |
      | VAT number | FR22222222222 |
      | DUNS       | 12-345-6789   |

  Scenario: The last business identifier of a business entity cannot be removed
    Given there is a business entity with the following details:
      | name                | Kept Identifier Entity |
      | legal_name          | Kept SAS               |
      | status              | active                 |
      | billing_as_shipping | 1                      |
    And the business entity has the following billing addresses:
      | alias   | address1    | city  | postcode | country_id | is_default |
      | Billing | 1 Main St   | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR12345678901 |
    And I add the business entity
    When I edit the business identifiers of the business entity "Kept Identifier Entity" with:
      | label | value |
    Then I should get an error that a business identifier is missing
    And the business entity "Kept Identifier Entity" should carry the following business identifiers:
      | label      | value         |
      | VAT number | FR12345678901 |

  Scenario: A business identifier is only reported as already used within the same billing country
    Given there is a business entity with the following details:
      | name                | Duplicate Holder     |
      | legal_name          | Duplicate Holder SAS |
      | status              | active               |
      | billing_as_shipping | 1                    |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR55555555555 |
    And I add the business entity
    When I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | FR55555555555 |
    Then they should already be used by the business entity "Duplicate Holder"
    When I look for the following business identifiers in country 3:
      | label      | value         |
      | VAT number | FR55555555555 |
    Then they should not be used by any other business entity
    When I look for the following business identifiers in country 8:
      | label | value         |
      | SIRET | FR55555555555 |
    Then they should not be used by any other business entity
    When I check the following business identifiers of "Duplicate Holder" against country 8:
      | label      | value         |
      | VAT number | FR55555555555 |
    Then they should not be used by any other business entity

  Scenario: An identifier the edited business entity already carries is not reported again
    Given there is a business entity with the following details:
      | name                | First Holder     |
      | legal_name          | First Holder SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value          |
      | VAT number | FR66666666666  |
      | SIRET      | 66666666600066 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Second Holder     |
      | legal_name          | Second Holder SAS |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 2 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value          |
      | VAT number | FR66666666666  |
      | SIRET      | 77777777700077 |
      | DUNS       | 66666666600066 |
    And I add the business entity
    When I check the following business identifiers of "Second Holder" against country 8:
      | label      | value          |
      | VAT number | FR66666666666  |
      | SIRET      | 66666666600066 |
    Then they should already be used by the business entity "First Holder"

  Scenario: Without a country, the default billing country of the edited business entity is used
    Given there is a business entity with the following details:
      | name                | French Holder     |
      | legal_name          | French Holder SAS |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR77777777777 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | French Editor     |
      | legal_name          | French Editor SAS |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 2 Main St | Paris | 75001    | 8          | 1          |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Moved Editor     |
      | legal_name          | Moved Editor SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
    And the business entity has the following billing addresses:
      | alias       | address1    | city   | postcode | country_id | is_default |
      | Old billing | 3 Main St   | Paris  | 75001    | 8          | 0          |
      | Billing     | 4 Main St   | Berlin | 10115    | 1          | 1          |
    And I add the business entity
    When I check the following business identifiers of "French Editor" without country:
      | label      | value         |
      | VAT number | FR77777777777 |
    Then they should already be used by the business entity "French Holder"
    When I check the following business identifiers of "Moved Editor" without country:
      | label      | value         |
      | VAT number | FR77777777777 |
    Then they should not be used by any other business entity

  Scenario: Without a country, a deleted billing address does not give the billing country
    Given there is a business entity with the following details:
      | name                | Paris Holder     |
      | legal_name          | Paris Holder SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR20202020202 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Relocated Editor     |
      | legal_name          | Relocated Editor SAS |
      | status              | active               |
      | billing_as_shipping | 1                    |
    And the business entity has the following billing addresses:
      | alias       | address1  | city   | postcode | country_id | is_default |
      | Old billing | 2 Main St | Paris  | 75001    | 8          | 1          |
      | Billing     | 3 Main St | Berlin | 10115    | 1          | 0          |
    And I add the business entity
    When the address with alias "Old billing" for business entity "Relocated Editor" is soft deleted
    And I check the following business identifiers of "Relocated Editor" without country:
      | label      | value         |
      | VAT number | FR20202020202 |
    Then they should not be used by any other business entity

  Scenario: A deleted business entity is not reported as using a business identifier
    Given there is a business entity with the following details:
      | name                | Deleted Holder     |
      | legal_name          | Deleted Holder SAS |
      | status              | active             |
      | billing_as_shipping | 1                  |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR88888888888 |
    And I add the business entity
    When I delete the business entity "Deleted Holder"
    And I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | FR88888888888 |
    Then they should not be used by any other business entity

  Scenario: A business entity whose billing address was deleted is not reported in that country
    Given there is a business entity with the following details:
      | name                | Unaddressed Holder     |
      | legal_name          | Unaddressed Holder SAS |
      | status              | active                 |
      | billing_as_shipping | 1                      |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR99999999999 |
    And I add the business entity
    When the address with alias "Billing" for business entity "Unaddressed Holder" is soft deleted
    And I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | FR99999999999 |
    Then they should not be used by any other business entity

  Scenario: A business entity that only delivers to a country is not reported in that country
    Given there is a business entity with the following details:
      | name                | Delivering Holder     |
      | legal_name          | Delivering Holder SAS |
      | status              | active                |
      | billing_as_shipping | 0                     |
    And the business entity has the following billing addresses:
      | alias   | address1  | city   | postcode | country_id | is_default |
      | Billing | 1 Main St | Berlin | 10115    | 1          | 1          |
    And the business entity has the following shipping addresses:
      | alias    | address1  | city  | postcode | country_id | is_default | phone      | phone_mobile |
      | Shipping | 2 Main St | Paris | 75001    | 8          | 1          | 0499887766 | 0655443322   |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | DE10101010101 |
    And I add the business entity
    When I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | DE10101010101 |
    Then they should not be used by any other business entity
    When I look for the following business identifiers in country 1:
      | label      | value         |
      | VAT number | DE10101010101 |
    Then they should already be used by the business entity "Delivering Holder"

  Scenario: A soft-deleted business identifier type cannot be attached, and nothing of the edit is applied
    Given there is a business entity with the following details:
      | name                | Retired Type Holder     |
      | legal_name          | Retired Type Holder SAS |
      | status              | active                  |
      | billing_as_shipping | 1                       |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR13131313131 |
    And I add the business entity
    And the business identifier type "LEI" is soft deleted
    And the business identifier type "LEI" should not be offered
    When I rename the business entity "Retired Type Holder" to "Renamed Holder" with the business identifiers:
      | label      | value                |
      | VAT number | FR13131313131        |
      | LEI        | 5493001KJTIIGC8Y1R12 |
    Then I should get an error that the business identifier type was not found
    And the business entity "Renamed Holder" should not exist in the database
    And the business entity "Retired Type Holder" should carry the following business identifiers:
      | label      | value         |
      | VAT number | FR13131313131 |

  Scenario: A business identifier type soft-deleted after being attached stays saveable
    Given there is a business entity with the following details:
      | name                | Kept Type Holder     |
      | legal_name          | Kept Type Holder SAS |
      | status              | active               |
      | billing_as_shipping | 1                    |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR14141414141 |
      | EIN        | 12-3456789    |
    And I add the business entity
    And the business identifier type "EIN" is soft deleted
    When I edit the business identifiers of the business entity "Kept Type Holder" with:
      | label      | value         |
      | VAT number | FR14141414141 |
      | EIN        | 98-7654321    |
    Then the business entity "Kept Type Holder" should carry the following business identifiers:
      | label      | value         |
      | VAT number | FR14141414141 |
      | EIN        | 98-7654321    |

  Scenario: Editing only the business identifiers refreshes updated_at
    Given there is a business entity with the following details:
      | name                | Reidentified Entity |
      | legal_name          | Reidentified SAS    |
      | status              | active              |
      | billing_as_shipping | 1                   |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR31313131313 |
    And I add the business entity
    And the business entity "Reidentified Entity" was last updated an hour ago
    When I edit the business identifiers of the business entity "Reidentified Entity" with:
      | label      | value         |
      | VAT number | FR32323232323 |
    Then the business entity "Reidentified Entity" should have a refreshed updated_at

  Scenario: A business entity cannot be created with a soft-deleted business identifier type
    Given the business identifier type "LEI" is soft deleted
    And there is a business entity with the following details:
      | name                | Retired Type Creation     |
      | legal_name          | Retired Type Creation SAS |
      | status              | active                    |
      | billing_as_shipping | 1                         |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value                |
      | VAT number | FR33333333333        |
      | LEI        | 5493001KJTIIGC8Y1R13 |
    When I add the business entity
    Then I should get an error that the business identifier type was not found
    And the business entity "Retired Type Creation" should not exist in the database

  Scenario: A business identifier is only reported in the default billing country of the business entity holding it
    Given there is a business entity with the following details:
      | name                | Two Countries Holder     |
      | legal_name          | Two Countries Holder SAS |
      | status              | active                   |
      | billing_as_shipping | 1                        |
    And the business entity has the following billing addresses:
      | alias          | address1  | city   | postcode | country_id | is_default |
      | Berlin billing | 2 Main St | Berlin | 10115    | 1          | 0          |
      | Paris billing  | 1 Main St | Paris  | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | FR34343434343 |
    And I add the business entity
    When I look for the following business identifiers in country 1:
      | label      | value         |
      | VAT number | FR34343434343 |
    Then they should not be used by any other business entity
    When I look for the following business identifiers in country 8:
      | label      | value         |
      | VAT number | FR34343434343 |
    Then they should already be used by the business entity "Two Countries Holder"

  Scenario: Without a country, a shipping address does not give the billing country
    Given there is a business entity with the following details:
      | name                | Berlin Holder     |
      | legal_name          | Berlin Holder SAS |
      | status              | active            |
      | billing_as_shipping | 1                 |
    And the business entity has the following billing addresses:
      | alias   | address1  | city   | postcode | country_id | is_default |
      | Billing | 1 Main St | Berlin | 10115    | 1          | 1          |
    And the business entity has the following business identifiers:
      | label      | value         |
      | VAT number | DE35353535353 |
    And I add the business entity
    And there is a business entity with the following details:
      | name                | Shipping Editor     |
      | legal_name          | Shipping Editor SAS |
      | status              | active              |
      | billing_as_shipping | 0                   |
    And the business entity has the following billing addresses:
      | alias       | address1  | city  | postcode | country_id | is_default |
      | Old billing | 2 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following shipping addresses:
      | alias    | address1  | city   | postcode | country_id | is_default | phone      | phone_mobile |
      | Shipping | 3 Main St | Berlin | 10115    | 1          | 1          | 0499887766 | 0655443322   |
    And I add the business entity
    When the address with alias "Old billing" for business entity "Shipping Editor" is soft deleted
    And I check the following business identifiers of "Shipping Editor" without country:
      | label      | value         |
      | VAT number | DE35353535353 |
    Then they should not be used by any other business entity

  Scenario: Several submitted business identifiers are each matched against their own type
    Given there is a business entity with the following details:
      | name                | Multi Holder     |
      | legal_name          | Multi Holder SAS |
      | status              | active           |
      | billing_as_shipping | 1                |
    And the business entity has the following billing addresses:
      | alias   | address1  | city  | postcode | country_id | is_default |
      | Billing | 1 Main St | Paris | 75001    | 8          | 1          |
    And the business entity has the following business identifiers:
      | label      | value          |
      | VAT number | FR40404040404  |
      | SIRET      | 12345678900099 |
    And I add the business entity
    When I look for the following business identifiers in country 8:
      | label      | value          |
      | VAT number | FR41414141414  |
      | SIRET      | 12345678900099 |
    Then they should already be used by the business entity "Multi Holder"
    When I look for the following business identifiers in country 8:
      | label      | value          |
      | SIRET      | FR40404040404  |
      | VAT number | 12345678900099 |
    Then they should not be used by any other business entity

@restore-all-tables-before-feature
@store
Feature: store management
  In order to manage physical store locations
  As a BO user
  I should be able to add, edit, toggle and delete stores

  Background:
    Given language "language1" with locale "en-US" exists
    And language with iso code "en" is the default one
    And language "language2" with locale "fr-FR" exists
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_second_shop" and color "red" for the group "default_shop_group"

  # ──────────────────────────────────────────────────────────────
  # Toggle
  # ──────────────────────────────────────────────────────────────

  Scenario: Toggle store status
    When I add store "storeToggle" using command with the following properties:
      | name[en-US]     | Toggle Store     |
      | active          | true             |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | 48.8566          |
      | longitude       | 2.3522           |
      | country         | France           |
    Then the store "storeToggle" should have status enabled
    When I toggle "storeToggle"
    Then the store "storeToggle" should have status disabled
    When I toggle "storeToggle"
    Then the store "storeToggle" should have status enabled

  # ──────────────────────────────────────────────────────────────
  # Bulk status
  # ──────────────────────────────────────────────────────────────

  Scenario: Bulk enable and disable stores
    When I add store "StorePau" using command with the following properties:
      | name[en-US]     | StorePau               |
      | active          | true                   |
      | address1[en-US] | 1 rue de la republique |
      | city            | Pau                    |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And I add store "StoreSerresCastet" using command with the following properties:
      | name[en-US]     | StoreSerresCastet      |
      | active          | true                   |
      | address1[en-US] | 1 rue de la foire      |
      | city            | Serres-Castet          |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And I add store "StoreBuros" using command with the following properties:
      | name[en-US]     | StoreBuros             |
      | active          | true                   |
      | address1[en-US] | 1 chemin de carrere    |
      | city            | Buros                  |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    Then stores "StorePau, StoreSerresCastet, StoreBuros" should be enabled
    When I disable multiple stores "StorePau, StoreSerresCastet" using bulk action
    Then stores "StorePau, StoreSerresCastet" should be disabled
    Then stores "StoreBuros" should be enabled
    When I enable multiple stores "StorePau, StoreSerresCastet" using bulk action
    Then stores "StorePau, StoreSerresCastet, StoreBuros" should be enabled

  # ──────────────────────────────────────────────────────────────
  # Delete
  # ──────────────────────────────────────────────────────────────

  Scenario: Delete a store
    When I add store "StorePau" using command with the following properties:
      | name[en-US]     | StorePau               |
      | active          | true                   |
      | address1[en-US] | 1 rue de la republique |
      | city            | Pau                    |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And I add store "StoreSerresCastet" using command with the following properties:
      | name[en-US]     | StoreSerresCastet      |
      | active          | true                   |
      | address1[en-US] | 1 rue de la foire      |
      | city            | Serres-Castet          |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And stores "StorePau, StoreSerresCastet" should exist
    When I delete store "StorePau"
    Then stores "StorePau" should be deleted
    And stores "StoreSerresCastet" should exist

  Scenario: Bulk delete stores
    When I add store "StorePau" using command with the following properties:
      | name[en-US]     | StorePau               |
      | active          | true                   |
      | address1[en-US] | 1 rue de la republique |
      | city            | Pau                    |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And I add store "StoreSerresCastet" using command with the following properties:
      | name[en-US]     | StoreSerresCastet      |
      | active          | true                   |
      | address1[en-US] | 1 rue de la foire      |
      | city            | Serres-Castet          |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And I add store "StoreBuros" using command with the following properties:
      | name[en-US]     | StoreBuros             |
      | active          | true                   |
      | address1[en-US] | 1 chemin de carrere    |
      | city            | Buros                  |
      | latitude        | 43.2951                |
      | longitude       | -0.370797              |
      | country         | France                 |
    And stores "StorePau, StoreSerresCastet, StoreBuros" should exist
    When I delete stores "StorePau, StoreBuros" using bulk action
    Then stores "StorePau, StoreBuros" should be deleted
    And stores "StoreSerresCastet" should exist

  # ──────────────────────────────────────────────────────────────
  # Add via CQRS command
  # ──────────────────────────────────────────────────────────────

  Scenario: Add a store via command with all fields
    When I add store "storeFrance" using command with the following properties:
      | name[en-US]     | My shop                |
      | name[fr-FR]     | Ma boutique            |
      | active          | true                   |
      | address1[en-US] | 1 peace street         |
      | address1[fr-FR] | 1 rue de la paix       |
      | address2[en-US] | building B             |
      | address2[fr-FR] | bâtiment B             |
      | city            | Paris                  |
      | postcode        | 75001                  |
      | latitude        | 48.856600              |
      | longitude       | 2.352200               |
      | country         | France                 |
      | phone           | 0612345678             |
      | fax             | 0112345678             |
      | email           | boutique@example.com   |
      | note[en-US]     | Closed on holidays     |
      | note[fr-FR]     | Fermé les jours fériés |
    Then store "storeFrance" should have the following properties:
      | name[en-US]     | My shop                |
      | name[fr-FR]     | Ma boutique            |
      | active          | true                   |
      | address1[en-US] | 1 peace street         |
      | address1[fr-FR] | 1 rue de la paix       |
      | city            | Paris                  |
      | postcode        | 75001                  |
      | latitude        | 48.8566                |
      | longitude       | 2.3522                 |
      | country         | France                 |
      | phone           | 0612345678             |
      | fax             | 0112345678             |
      | email           | boutique@example.com   |
      | note[en-US]     | Closed on holidays     |
      | note[fr-FR]     | Fermé les jours fériés |

  Scenario: Add a store with whole-number coordinates
    When I add store "storeWholeCoordinates" using command with the following properties:
      | name[en-US]     | Whole coordinates |
      | address1[en-US] | 1 rue de la paix  |
      | city            | Paris             |
      | latitude        | 48                |
      | longitude       | -2                |
      | country         | France            |
    Then store "storeWholeCoordinates" should have the following properties:
      | latitude  | 48 |
      | longitude | -2 |

  Scenario: Coordinates out of the geographic bounds raise an error
    When I add store "storeOutOfRangeLatitude" using command with the following properties:
      | name[en-US]     | Out of range     |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | 10000            |
      | longitude       | 2.3522           |
      | country         | France           |
    Then I should get a store constraint error with code "INVALID_LATITUDE"
    When I add store "storeOutOfRangeLongitude" using command with the following properties:
      | name[en-US]     | Out of range     |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | 48.8566          |
      | longitude       | -180.5           |
      | country         | France           |
    Then I should get a store constraint error with code "INVALID_LONGITUDE"
    When I add store "storeBounds" using command with the following properties:
      | name[en-US]     | Bounds           |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | -90              |
      | longitude       | 180              |
      | country         | France           |
    Then store "storeBounds" should have the following properties:
      | latitude  | -90 |
      | longitude | 180 |
    When I edit store "storeBounds" with the following properties:
      | latitude | 200 |
    Then I should get a store constraint error with code "INVALID_LATITUDE"
    When I edit store "storeBounds" with the following properties:
      | longitude | 10000 |
    Then I should get a store constraint error with code "INVALID_LONGITUDE"
    And store "storeBounds" should have the following properties:
      | latitude  | -90 |
      | longitude | 180 |

  Scenario: Add and edit the shop association of a store
    When I add store "storeShops" using command with the following properties:
      | name[en-US]      | Multistore store |
      | address1[en-US]  | 1 rue de la paix |
      | city             | Paris            |
      | country          | France           |
      | shop_association | shop1,shop2      |
    Then store "storeShops" should have the following properties:
      | shop_association | shop1,shop2 |
    When I edit store "storeShops" with the following properties:
      | shop_association | shop2 |
    Then store "storeShops" should have the following properties:
      | shop_association | shop2 |
    When I edit store "storeShops" with the following properties:
      | shop_association | |
    Then I should get a store constraint error with code "INVALID_SHOP_ASSOCIATION"
    And store "storeShops" should have the following properties:
      | shop_association | shop2 |

  Scenario: Editing a store without its shop association keeps it, whatever the shop context
    Given single shop context is loaded
    When I add store "storeOtherShop" using command with the following properties:
      | name[en-US]      | Second shop store |
      | address1[en-US]  | 2 rue de la paix  |
      | city             | Paris             |
      | country          | France            |
      | shop_association | shop2             |
    And I edit store "storeOtherShop" with the following properties:
      | city | Lyon |
    Then store "storeOtherShop" should have the following properties:
      | city             | Lyon  |
      | shop_association | shop2 |

  Scenario: Editing a localized field of a store in one language keeps the other languages
    When I add store "storeLanguages" using command with the following properties:
      | name[en-US]     | English name    |
      | name[fr-FR]     | Nom français    |
      | address1[en-US] | 3 rue de la paix |
      | address1[fr-FR] | 3 rue de la paix FR |
      | city            | Paris           |
      | country         | France          |
    And I edit store "storeLanguages" with the following properties:
      | name[fr-FR] | Nouveau nom |
    Then store "storeLanguages" should have the following properties:
      | name[en-US]     | English name        |
      | name[fr-FR]     | Nouveau nom         |
      | address1[en-US] | 3 rue de la paix    |
      | address1[fr-FR] | 3 rue de la paix FR |
      | city            | Paris               |

  Scenario: Adding a store for a country that does not exist raises an error
    When I add store "storeUnknownCountry" using command with the following properties:
      | name[en-US]     | Unknown country  |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | country         | Atlantis         |
    Then I should get a store constraint error with code "INVALID_COUNTRY"

  Scenario: Add a store for a country that requires a state
    When I add store "storeUS" using command with the following properties:
      | name[en-US]     | My US Store     |
      | active          | true            |
      | address1[en-US] | 100 Main Street |
      | city            | Montgomery      |
      | postcode        | 36101           |
      | latitude        | 32.361538       |
      | longitude       | -86.279118      |
      | country         | United States   |
      | state           | Alabama         |
    Then store "storeUS" should have the following properties:
      | city      | Montgomery    |
      | country   | United States |
      | state     | Alabama       |

  Scenario: Adding a store with a state for a country that has no states raises an error
    When I add store "storeInvalid" using command with the following properties:
      | name[en-US]     | Invalid Store    |
      | active          | true             |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | 48.856600        |
      | longitude       | 2.352200         |
      | country         | France           |
      | state           | Alabama          |
    Then I should get a store constraint error with code "STATE_COUNTRY_MISMATCH"

  Scenario: Adding a store with a state belonging to another country raises an error
    When I add store "storeWrongState" using command with the following properties:
      | name[en-US]     | Wrong State Store |
      | active          | true              |
      | address1[en-US] | 100 Main Street   |
      | city            | Montgomery        |
      | postcode        | 36101             |
      | country         | United States     |
      | state           | Ontario           |
    Then I should get a store constraint error with code "STATE_NOT_IN_COUNTRY"

  # ──────────────────────────────────────────────────────────────
  # Edit via CQRS command
  # ──────────────────────────────────────────────────────────────

  Scenario: Edit a store via command
    When I add store "storeEditable" using command with the following properties:
      | name[en-US]     | Original Name    |
      | name[fr-FR]     | Nom d'origine    |
      | active          | true             |
      | address1[en-US] | 1 peace street   |
      | address1[fr-FR] | 1 rue de la paix |
      | city            | Paris            |
      | postcode        | 75001            |
      | latitude        | 48.856600        |
      | longitude       | 2.352200         |
      | country         | France           |
    When I edit store "storeEditable" with the following properties:
      | name[en-US] | Updated Name |
      | name[fr-FR] | Nom modifié  |
      | city        | Lyon         |
      | postcode    | 69001        |
      | phone       | 0698765432   |
    Then store "storeEditable" should have the following properties:
      | name[en-US] | Updated Name |
      | name[fr-FR] | Nom modifié  |
      | city        | Lyon         |
      | postcode    | 69001        |
      | phone       | 0698765432   |

  Scenario: Edit a store's opening hours
    When I add store "storeHours" using command with the following properties:
      | name[en-US]     | Hours Store      |
      | active          | true             |
      | address1[en-US] | 1 rue de la paix |
      | city            | Paris            |
      | latitude        | 48.856600        |
      | longitude       | 2.352200         |
      | country         | France           |
    When I edit store "storeHours" opening hours with the following schedule:
      | day              | open  | close |
      | Monday[en-US]    | 09:00 | 18:00 |
      | Monday[fr-FR]    | 08:30 | 19:00 |
      | Tuesday[en-US]   | 09:00 | 18:00 |
      | Tuesday[fr-FR]   | 08:30 | 19:00 |
      | Wednesday[en-US] | 09:00 | 18:00 |
      | Wednesday[fr-FR] | 08:30 | 19:00 |
      | Thursday[en-US]  | 09:00 | 18:00 |
      | Thursday[fr-FR]  | 08:30 | 19:00 |
      | Friday[en-US]    | 09:00 | 17:00 |
      | Friday[fr-FR]    | 08:30 | 18:00 |
      | Saturday[en-US]  |       |       |
      | Saturday[fr-FR]  |       |       |
      | Sunday[en-US]    | Closed      |       |
      | Sunday[fr-FR]    | Fermé      |       |
    Then store "storeHours" should have the following opening hours:
      | day              | open  | close |
      | Monday[en-US]    | 09:00 | 18:00 |
      | Monday[fr-FR]    | 08:30 | 19:00 |
      | Tuesday[en-US]   | 09:00 | 18:00 |
      | Tuesday[fr-FR]   | 08:30 | 19:00 |
      | Wednesday[en-US] | 09:00 | 18:00 |
      | Wednesday[fr-FR] | 08:30 | 19:00 |
      | Thursday[en-US]  | 09:00 | 18:00 |
      | Thursday[fr-FR]  | 08:30 | 19:00 |
      | Friday[en-US]    | 09:00 | 17:00 |
      | Friday[fr-FR]    | 08:30 | 18:00 |
      | Saturday[en-US]  |       |       |
      | Saturday[fr-FR]  |       |       |
      | Sunday[en-US]    | Closed      |       |
      | Sunday[fr-FR]    | Fermé      |       |

  Scenario: Editing a store to a country with states without providing a state raises an error
    When I add store "storeCountryEdit" using command with the following properties:
      | name[en-US]     | Country Edit Store |
      | active          | true               |
      | address1[en-US] | 1 rue de la paix   |
      | city            | Paris              |
      | latitude        | 48.856600          |
      | longitude       | 2.352200           |
      | country         | France             |
    When I edit store "storeCountryEdit" with the following properties:
      | country | United States |
    Then I should get a store constraint error with code "INVALID_STATE"

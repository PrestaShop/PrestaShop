# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s alias --tags search_settings
@restore-search-configuration-before-feature
@restore-shops-after-feature
@restore-search-configuration-after-feature
@clear-cache-before-feature
@search_settings
Feature: Read and update the search settings with the CQRS layer
  As an API client
  I need to read and update the indexation, the search options and the weights of the search for a shop constraint

  Scenario: Update every search setting
    When I update the search settings in all shops context with the following values:
      | automaticIndexing        | false       |
      | searchWithinWord         | true        |
      | searchExactEndMatch      | true        |
      | fuzzySearch              | false       |
      | fuzzyMaxWords            | 6           |
      | fuzzyMaxDifference       | 4           |
      | maxWordLength            | 20          |
      | minWordLength            | 2           |
      | blacklistedWords[en-US]  | the\|of\|at |
      | productNameWeight        | 9           |
      | referenceWeight          | 8           |
      | shortDescriptionWeight   | 7           |
      | descriptionWeight        | 6           |
      | categoryWeight           | 5           |
      | brandWeight              | 4           |
      | tagsWeight               | 3           |
      | attributesWeight         | 2           |
      | featuresWeight           | 1           |
    Then the search settings in all shops context should be:
      | automaticIndexing        | false       |
      | searchWithinWord         | true        |
      | searchExactEndMatch      | true        |
      | fuzzySearch              | false       |
      | fuzzyMaxWords            | 6           |
      | fuzzyMaxDifference       | 4           |
      | maxWordLength            | 20          |
      | minWordLength            | 2           |
      | blacklistedWords[en-US]  | the\|of\|at |
      | productNameWeight        | 9           |
      | referenceWeight          | 8           |
      | shortDescriptionWeight   | 7           |
      | descriptionWeight        | 6           |
      | categoryWeight           | 5           |
      | brandWeight              | 4           |
      | tagsWeight               | 3           |
      | attributesWeight         | 2           |
      | featuresWeight           | 1           |
    # The keys are the ones of the back office page
    And the search configuration "PS_SEARCH_INDEXATION" should be disabled in all shops context
    And the search configuration "PS_SEARCH_FUZZY_MAX_LOOP" should be "6" in all shops context
    And the search configuration "PS_SEARCH_WEIGHT_PNAME" should be "9" in all shops context
    And the search blacklist in language "en-US" should be "the|of|at" in all shops context

  Scenario: Only the settings set are updated
    When I update the search settings in all shops context with the following values:
      | automaticIndexing | true |
      | referenceWeight   | 12   |
    Then the search settings in all shops context should be:
      | automaticIndexing       | true        |
      | fuzzySearch             | false       |
      | fuzzyMaxWords           | 6           |
      | blacklistedWords[en-US] | the\|of\|at |
      | productNameWeight       | 9           |
      | referenceWeight         | 12          |
      | featuresWeight          | 1           |

  Scenario: Zero is a valid value
    When I update the search settings in all shops context with the following values:
      | fuzzyMaxWords | 0 |
      | minWordLength | 0 |
      | tagsWeight    | 0 |
    Then the search settings in all shops context should be:
      | fuzzyMaxWords | 0 |
      | minWordLength | 0 |
      | tagsWeight    | 0 |

  Scenario: Invalid search settings are refused
    When I update the search settings in all shops context with the following values:
      | fuzzyMaxWords | -1 |
    Then I should get an error that the search setting is invalid because of "INVALID_FUZZY_MAX_WORDS"
    When I update the search settings in all shops context with the following values:
      | fuzzyMaxDifference | -1 |
    Then I should get an error that the search setting is invalid because of "INVALID_FUZZY_MAX_DIFFERENCE"
    When I update the search settings in all shops context with the following values:
      | maxWordLength | -1 |
    Then I should get an error that the search setting is invalid because of "INVALID_MAX_WORD_LENGTH"
    When I update the search settings in all shops context with the following values:
      | minWordLength | -1 |
    Then I should get an error that the search setting is invalid because of "INVALID_MIN_WORD_LENGTH"
    When I update the search settings in all shops context with the following values:
      | blacklistedWords[en-US] | the\|<script> |
    Then I should get an error that the search setting is invalid because of "INVALID_BLACKLISTED_WORDS"
    When I update the search settings in all shops context with the following values:
      | brandWeight | -3 |
    Then I should get an error that the search setting is invalid because of "INVALID_WEIGHT"
    # Nothing was saved
    And the search settings in all shops context should be:
      | fuzzyMaxWords           | 0           |
      | maxWordLength           | 20          |
      | blacklistedWords[en-US] | the\|of\|at |
      | brandWeight             | 4           |

  Scenario: A setting updated for a shop does not change the other shops
    Given I enable multishop feature
    And shop "shop1" with name "test_shop" exists
    And shop group "default_shop_group" with name "Default" exists
    And I add a shop "shop2" with name "test_shop2" and color "blue" for the group "default_shop_group"
    And I update the search settings in all shops context with the following values:
      | productNameWeight | 6  |
      | referenceWeight   | 10 |
    When I update the search settings for shop "shop2" with the following values:
      | productNameWeight | 15 |
    Then the search settings for shop "shop2" should be:
      | productNameWeight | 15 |
      | referenceWeight   | 10 |
    And shop "shop2" should override the search configuration "PS_SEARCH_WEIGHT_PNAME"
    # The settings which are not set are not overridden: the shop keeps following the all shops value
    And shop "shop2" should not override the search configuration "PS_SEARCH_WEIGHT_REF"
    And the search settings for shop "shop1" should be:
      | productNameWeight | 6  |
      | referenceWeight   | 10 |
    And the search settings in all shops context should be:
      | productNameWeight | 6 |
    When I update the search settings in all shops context with the following values:
      | referenceWeight | 11 |
    Then the search settings for shop "shop2" should be:
      | productNameWeight | 15 |
      | referenceWeight   | 11 |

  Scenario: A setting updated for a shop group applies to its shops which do not override it
    When I update the search settings for shop group "default_shop_group" with the following values:
      | fuzzySearch       | true |
      | productNameWeight | 7    |
    Then the search settings for shop group "default_shop_group" should be:
      | fuzzySearch       | true |
      | productNameWeight | 7    |
    And the search settings for shop "shop1" should be:
      | fuzzySearch       | true |
      | productNameWeight | 7    |
    And the search settings for shop "shop2" should be:
      | fuzzySearch       | true |
      | productNameWeight | 15   |
    And the search settings in all shops context should be:
      | fuzzySearch       | false |
      | productNameWeight | 6     |

  Scenario: The search settings are refused for a list of shops or a non-existent shop
    When I update the search settings for shops "shop1,shop2" with the following values:
      | productNameWeight | 3 |
    Then I should get an error that the search settings do not support a list of shops
    When I update the search settings for a non-existent shop with the following values:
      | productNameWeight | 3 |
    Then I should get an error that the shop of the search settings does not exist
    When I read the search settings for a non-existent shop
    Then I should get an error that the shop of the search settings does not exist
    And the search settings in all shops context should be:
      | productNameWeight | 6 |

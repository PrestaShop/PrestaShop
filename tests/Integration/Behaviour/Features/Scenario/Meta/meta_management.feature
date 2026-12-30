# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s meta
@restore-all-tables-before-feature
Feature: Meta management (Traffic & Seo)
  PrestaShop allows BO users to manage page metadata - title, description, keywords, url_rewrite etc...
  As a BO user I must be able to create, edit, delete and update meta data.

  Background:
    Given language with iso code "en" is the default one

  Scenario: Create new metadata
    When I add meta "meta1" with following properties:
      | page name          | pdf-order-return                     |
      | title[en-US]       | page title in default language       |
      | description[en-US] | meta description in default language |
      | url rewrite[en-US] | rewrite-url-default                  |
    Then meta "meta1" should have following properties:
      | page name          | pdf-order-return                     |
      | title[en-US]       | page title in default language       |
      | description[en-US] | meta description in default language |
      | url rewrite[en-US] | rewrite-url-default                  |

  Scenario: Creating new metadata without default language for url rewrite should not be allowed
    When I add meta "meta2" with following properties:
      | page name          | pdf-invoice |
      | url rewrite[en-US] |             |
    Then I should get error that url rewrite value is incorrect

  Scenario: Creating new metadata with invalid url rewrite should not be allowed when ascended chars setting is turned off
    but allowed then the setting is on
    Given shop configuration for "PS_ALLOW_ACCENTED_CHARS_URL" is set to 0
    When I add meta "meta3" with following properties:
      | page name          | order-return |
      | url rewrite[en-US] | i-got-char-š |
    Then I should get error that url rewrite value is incorrect
    When shop configuration for "PS_ALLOW_ACCENTED_CHARS_URL" is set to 1
    And I add meta "meta3" with following properties:
      | page name          | order-return |
      | url rewrite[en-US] | i-got-char-š |
    Then meta "meta3" should have following properties:
      | page name          | order-return |
      | url rewrite[en-US] | i-got-char-š |

  Scenario: Creating new metadata with unknown page name
    When I add meta "meta5" with following properties:
      | page name          | test-unknown      |
      | url rewrite[en-US] | test-page-unknown |
    Then I should get error that page name value is incorrect

  Scenario: Creating new metadata with already created page name
    When I add meta "meta6" with following properties:
      | page name          | index |
      | url rewrite[en-US] | index |
    Then I should get error that page name value is incorrect

  Scenario: Update existing metadata
    Given meta "meta-index" for page "index" exists
    When I edit meta "meta-index" with following properties:
      | page name          | index                                |
      | title[en-US]       | page title in default language       |
      | description[en-US] | meta description in default language |
      | url rewrite[en-US] | rewrite-url-default                  |
    Then meta "meta-index" should have following properties:
      | page name          | index                                |
      | title[en-US]       | page title in default language       |
      | description[en-US] | meta description in default language |
      | url rewrite[en-US] | rewrite-url-default                  |

  Scenario: Update index page allows to have empty rewrite url
    Given meta "meta-index" for page "index" exists
    When I edit meta "meta-index" with following properties:
      | url rewrite[en-US] |  |
    Then meta "meta-index" should have following properties:
      | url rewrite[en-US] |  |

  Scenario: Updating metadata without default language for url rewrite should not be allowed
    Given meta "meta-page-not-found" for page "pagenotfound" exists
    When I edit meta "meta-page-not-found" with following properties:
      | url rewrite[en-US] |  |
    Then I should get error that url rewrite value is incorrect

  Scenario: Updating metadata with invalid url rewrite should not be allowed when ascended chars setting is turned off
    but allowed when the setting is on
    Given meta "meta-index" for page "index" exists
    And shop configuration for "PS_ALLOW_ACCENTED_CHARS_URL" is set to 0
    When I edit meta "meta-index" with following properties:
      | url rewrite[en-US] | i-got-char-š |
    Then I should get error that url rewrite value is incorrect
    When shop configuration for "PS_ALLOW_ACCENTED_CHARS_URL" is set to 1
    And I edit meta "meta-index" with following properties:
      | url rewrite[en-US] | i-got-char-š |
    Then meta "meta-index" should have following properties:
      | page name          | index        |
      | url rewrite[en-US] | i-got-char-š |

  Scenario: Updating metadata with non existing page name
    Given meta "meta-index" for page "index" exists
    When I edit meta "meta-index" with following properties:
      | page name | i-dont-exist |
    Then I should get error that page name value is incorrect

  Scenario: Updating metadata with already existing page name
    Given meta "meta-index" for page "index" exists
    When I edit meta "meta-index" with following properties:
      | page name | pagenotfound |
    Then I should get error that page name value is incorrect

  Scenario: Fail to edit a meta item that does not exist
    Given meta "unknown-meta" does not exist
    When I edit meta "unknown-meta" with following properties:
      | title[en-US] | page title |
    Then I should get error that meta entity is not found

  Scenario: Get created page for customization layout
    When I add meta "meta14" with following properties:
      | page name          | pdf-order-slip      |
      | url rewrite[en-US] | rewrite-url-default |
    Then I get pages for customization layout
    And page "index" should exist in customization layout pages
    And page "pdf-order-slip" should exist in customization layout pages

  Scenario: Editing the texts of a meta in one language keeps the other languages
    Given language "fr" with locale "fr-FR" exists
    And meta "meta-index" for page "index" exists
    And I edit meta "meta-index" with following properties:
      | title[en-US]       | page title english       |
      | title[fr-FR]       | page title french        |
      | description[en-US] | meta description english |
      | description[fr-FR] | meta description french  |
      | url rewrite[en-US] | url-english              |
      | url rewrite[fr-FR] | url-french               |
    When I edit meta "meta-index" with following properties:
      | title[fr-FR]       | page title french edited        |
      | description[en-US] | meta description english edited |
    Then meta "meta-index" should have following properties:
      | title[en-US]       | page title english              |
      | title[fr-FR]       | page title french edited        |
      | description[en-US] | meta description english edited |
      | description[fr-FR] | meta description french         |
      | url rewrite[en-US] | url-english                     |
      | url rewrite[fr-FR] | url-french                      |

  Scenario: Editing the url rewrite of a meta in one language keeps the other languages
    Given language "fr" with locale "fr-FR" exists
    And meta "meta-best-sales" for page "best-sales" exists
    And I edit meta "meta-best-sales" with following properties:
      | url rewrite[en-US] | best-sales        |
      | url rewrite[fr-FR] | meilleures-ventes |
    When I edit meta "meta-best-sales" with following properties:
      | url rewrite[fr-FR] | meilleures-ventes-modifie |
    Then meta "meta-best-sales" should have following properties:
      | url rewrite[en-US] | best-sales                |
      | url rewrite[fr-FR] | meilleures-ventes-modifie |

# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s cms_page
@restore-all-tables-before-feature
Feature: CmsPageCategory Management
  As a BO user (or an Admin API client)
  I must be able to read the root category and get an error for an unknown parent

  Scenario: The root category can be read and has no parent
    Then the cms page category with id 1 should have no parent

  Scenario: Adding a category under an unknown parent is refused
    Given cms category with id 999999 does not exist
    When I add CMS page category "Orphan" with parent id 999999
    Then I should get an error that the cms page category was not found

  Scenario: Editing the texts of a category in one language keeps the other languages
    Given language "fr" with locale "fr-FR" exists
    And I add CMS page category "cms-category-one-language" with following localized properties:
      | name[en-US]             | One language          |
      | name[fr-FR]             | Une langue            |
      | link_rewrite[en-US]     | one-language          |
      | link_rewrite[fr-FR]     | une-langue            |
      | description[en-US]      | description english   |
      | description[fr-FR]      | description francaise |
      | meta_title[en-US]       | meta title english    |
      | meta_title[fr-FR]       | meta title francais   |
      | meta_description[en-US] | meta description en   |
      | meta_description[fr-FR] | meta description fr   |
    When I edit CMS page category "cms-category-one-language" with following localized properties:
      | meta_title[fr-FR]       | meta title francais edited  |
      | description[en-US]      | description english edited  |
    Then CMS page category "cms-category-one-language" should have following localized properties:
      | name[en-US]             | One language                |
      | name[fr-FR]             | Une langue                  |
      | link_rewrite[en-US]     | one-language                |
      | link_rewrite[fr-FR]     | une-langue                  |
      | description[en-US]      | description english edited  |
      | description[fr-FR]      | description francaise       |
      | meta_title[en-US]       | meta title english          |
      | meta_title[fr-FR]       | meta title francais edited  |
      | meta_description[en-US] | meta description en         |
      | meta_description[fr-FR] | meta description fr         |

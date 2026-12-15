# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s alias --tags indexed_products_count
@restore-search-index-before-feature
@restore-search-index-after-feature
@clear-cache-before-feature
@indexed_products_count
Feature: Count the products of the search index from Back Office (BO)
  As a BO user
  I need to see how many searchable products are indexed

  Scenario: Adding the missing products indexes every searchable product
    When I mark all products as not indexed for search
    Then no searchable product should be indexed in the default shop
    When I add the missing products to the search index
    Then all searchable products should be indexed in the default shop

  Scenario: Rebuilding the index indexes every searchable product
    When I mark all products as not indexed for search
    Then no searchable product should be indexed in the default shop
    When I rebuild the search index
    Then all searchable products should be indexed in the default shop
    And all searchable products should be indexed in all shops context

  Scenario: Indexing one product indexes only this product
    When I mark all products as not indexed for search
    And I index the product with id 1
    Then the product with id 1 should be indexed in the default shop
    And the product with id 2 should not be indexed in the default shop

  Scenario: Indexing a product that does not exist fails
    When I index the product with id 99999
    Then I should get an error that the product to index was not found

  Scenario: Counting the products of a shop that does not exist fails
    When I count the indexed products of a shop that does not exist
    Then I should get an error that the shop of the search indexation was not found

  Scenario: Counting the products of a shop group that does not exist fails
    When I count the indexed products of a shop group that does not exist
    Then I should get an error that the shop group of the search indexation was not found

  Scenario: Counting the products of a list of shops fails
    When I count the indexed products of a list of shops
    Then I should get an error that the shop context of the search indexation is not supported

  Scenario: Indexing a list of shops fails
    When I rebuild the search index of a list of shops
    Then I should get an error that the shop context of the search indexation is not supported

  Scenario: Inactive products and catalog-only products are not counted
    Then the default shop should have 19 searchable products
    When I add product "disabledProduct" with following information:
      | name[en-US] | disabled product |
      | type        | standard         |
    And I add product "catalogOnlyProduct" with following information:
      | name[en-US] | catalog only product |
      | type        | standard             |
    And I update product "catalogOnlyProduct" with following values:
      | visibility | catalog |
    And I add product "searchableProduct" with following information:
      | name[en-US] | searchable product |
      | type        | standard           |
    And I enable product "catalogOnlyProduct"
    And I enable product "searchableProduct"
    Then the default shop should have 20 searchable products

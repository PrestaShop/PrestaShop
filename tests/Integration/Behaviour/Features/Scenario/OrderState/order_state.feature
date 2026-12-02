# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s order_state
@restore-order-states-after-feature
Feature: OrderState
  Background:
    Given shop "shop1" with name "test_shop" exists
    And language "en" with locale "en-US" exists
    And language "fr" with locale "fr-FR" exists
    And I add a new order state "order_state_1st" with the following details:
      | name[en-US]     | The 1st Order State       |
      | name[fr-FR]     | Le 1er statut de commande |
      | color           | #123456                   |
      | isLoggable      | 0                         |
      | isInvoice       | 0                         |
      | isHidden        | 0                         |
      | hasSendMail     | 0                         |
      | hasPdfInvoice   | 0                         |
      | hasPdfDelivery  | 0                         |
      | isShipped       | 0                         |
      | isPaid          | 0                         |
      | isDelivery      | 0                         |
    And the order state "order_state_1st" should exist
    And I add a new order state "order_state_2nd" with the following details:
      | name[en-US]     | The 2nd Order State       |
      | name[fr-FR]     | Le 2e statut de commande  |
      | color           | #7890AB                   |
      | isLoggable      | 0                         |
      | isInvoice       | 0                         |
      | isHidden        | 0                         |
      | hasSendMail     | 0                         |
      | hasPdfInvoice   | 0                         |
      | hasPdfDelivery  | 0                         |
      | isShipped       | 0                         |
      | isPaid          | 0                         |
      | isDelivery      | 0                         |
    And the order state "order_state_2nd" should exist

  Scenario: Add new order state
    When I add a new order state "order_state_3rd" with the following details:
      | name[en-US]     | The 3rd Order State       |
      | name[fr-FR]     | Le 3e statut de commande  |
      | color           | #CDEF12                   |
      | isLoggable      | 0                         |
      | isInvoice       | 0                         |
      | isHidden        | 0                         |
      | hasSendMail     | 0                         |
      | hasPdfInvoice   | 0                         |
      | hasPdfDelivery  | 0                         |
      | isShipped       | 0                         |
      | isPaid          | 0                         |
      | isDelivery      | 0                         |
    And the order state "order_state_3rd" should have the following details:
      | name[en-US]     | The 3rd Order State       |
      | name[fr-FR]     | Le 3e statut de commande  |
      | color           | #CDEF12                   |
      | hasSendMail     | 0                         |
      | template[en-US] |                           |
      | template[fr-FR] |                           |
    ## Reset
    When I delete the order state "order_state_3rd"
    And the order state "order_state_3rd" should be deleted

  Scenario: Add new order state sending e-mails
    When I add a new order state "order_state_mail" with the following details:
      | name[en-US]     | The mail Order State      |
      | name[fr-FR]     | Le statut avec e-mail     |
      | color           | #CDEF12                   |
      | isLoggable      | 0                         |
      | isInvoice       | 0                         |
      | isHidden        | 0                         |
      | hasSendMail     | 1                         |
      | hasPdfInvoice   | 0                         |
      | hasPdfDelivery  | 0                         |
      | isShipped       | 0                         |
      | isPaid          | 0                         |
      | isDelivery      | 0                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    Then the order state "order_state_mail" should have the following details:
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |

  Scenario: Add new order state sending e-mails without templates
    When I add a new order state "order_state_no_template" with the following details:
      | name[en-US]     | The no template State     |
      | name[fr-FR]     | Le statut sans modèle     |
      | color           | #CDEF12                   |
      | isLoggable      | 0                         |
      | isInvoice       | 0                         |
      | isHidden        | 0                         |
      | hasSendMail     | 1                         |
      | hasPdfInvoice   | 0                         |
      | hasPdfDelivery  | 0                         |
      | isShipped       | 0                         |
      | isPaid          | 0                         |
      | isDelivery      | 0                         |
    Then I should get an error that the order state templates are missing

  Scenario: Add new order state sending e-mails with an unknown template
    When I add a new order state "order_state_unknown_template" with the following details:
      | name[en-US]     | The unknown template State |
      | name[fr-FR]     | Le statut au modèle inconnu |
      | color           | #CDEF12                    |
      | isLoggable      | 0                          |
      | isInvoice       | 0                          |
      | isHidden        | 0                          |
      | hasSendMail     | 1                          |
      | hasPdfInvoice   | 0                          |
      | hasPdfDelivery  | 0                          |
      | isShipped       | 0                          |
      | isPaid          | 0                          |
      | isDelivery      | 0                          |
      | template[en-US] | account                    |
      | template[fr-FR] | no_such_template           |
    Then I should get an order state constraint error with code "INVALID_TEMPLATE"

  Scenario: Add new order state not sending e-mails with an unknown template
    When I add a new order state "order_state_unknown_template_no_mail" with the following details:
      | name[en-US]     | The unknown template State  |
      | name[fr-FR]     | Le statut au modèle inconnu |
      | color           | #CDEF12                     |
      | isLoggable      | 0                           |
      | isInvoice       | 0                           |
      | isHidden        | 0                           |
      | hasSendMail     | 0                           |
      | hasPdfInvoice   | 0                           |
      | hasPdfDelivery  | 0                           |
      | isShipped       | 0                           |
      | isPaid          | 0                           |
      | isDelivery      | 0                           |
      | template[en-US] | account                     |
      | template[fr-FR] | no_such_template            |
    Then I should get an order state constraint error with code "INVALID_TEMPLATE"

  Scenario: Edit order state
    When I update the order state "order_state_1st" with the following details:
      | color           | #345678                   |
    And the order state "order_state_1st" should have the following details:
      | name[en-US]     | The 1st Order State       |
      | name[fr-FR]     | Le 1er statut de commande |
      | color           | #345678                   |
      | hasSendMail     | 0                         |
      | template[en-US] |                           |
      | template[fr-FR] |                           |

  Scenario: Edit order state (with Send Email disabled)
    When I update the order state "order_state_1st" with the following details:
      | color           | #345678                   |
      | hasSendMail     | 0                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    And the order state "order_state_1st" should have the following details:
      | name[en-US]     | The 1st Order State       |
      | name[fr-FR]     | Le 1er statut de commande |
      | color           | #345678                   |
      | hasSendMail     | 0                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |

  Scenario: Edit order state (with Send Email enabled)
    When I update the order state "order_state_1st" with the following details:
      | color           | #345678                   |
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    And the order state "order_state_1st" should have the following details:
      | name[en-US]     | The 1st Order State       |
      | name[fr-FR]     | Le 1er statut de commande |
      | color           | #345678                   |
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |

  Scenario: Edit order state with an unknown template
    When I update the order state "order_state_1st" with the following details:
      | hasSendMail     | 1                         |
      | template[en-US] | no_such_template          |
      | template[fr-FR] | account                   |
    Then I should get an order state constraint error with code "INVALID_TEMPLATE"
    And the order state "order_state_1st" should have the following details:
      | hasSendMail     | 0                         |
      | template[en-US] |                           |
      | template[fr-FR] |                           |
    # The template is checked even when the e-mails are disabled, so it cannot be enabled later with an invalid one
    When I update the order state "order_state_1st" with the following details:
      | hasSendMail     | 0                         |
      | template[en-US] | no_such_template          |
    Then I should get an order state constraint error with code "INVALID_TEMPLATE"
    And the order state "order_state_1st" should have the following details:
      | hasSendMail     | 0                         |
      | template[en-US] |                           |

  Scenario: Edit the template alone, then enable the e-mails alone
    When I update the order state "order_state_1st" with the following details:
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    Then the order state "order_state_1st" should have the following details:
      | hasSendMail     | 0                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    When I update the order state "order_state_1st" with the following details:
      | hasSendMail     | 1                         |
    Then the order state "order_state_1st" should have the following details:
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |

  Scenario: Updating the template in one language keeps the other languages
    When I update the order state "order_state_1st" with the following details:
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | account                   |
    And I update the order state "order_state_1st" with the following details:
      | template[fr-FR] | order_conf                |
    Then the order state "order_state_1st" should have the following details:
      | hasSendMail     | 1                         |
      | template[en-US] | account                   |
      | template[fr-FR] | order_conf                |

  Scenario: Delete order state
    When I delete the order state "order_state_1st"
    And the order state "order_state_1st" should be deleted
    And the order state "order_state_1st" should exist

  Scenario: Bulk Delete
    When I bulk delete order states "order_state_1st,order_state_2nd"
    And the order state "order_state_1st" should be deleted
    And the order state "order_state_1st" should exist
    And the order state "order_state_2nd" should be deleted
    And the order state "order_state_2nd" should exist

  Scenario: Bulk delete keeps the unremovable order states
    Given the order state "order_state_2nd" is unremovable
    When I bulk delete order states "order_state_1st,order_state_2nd"
    Then I should get an error that some order states could not be deleted
    And the order state "order_state_1st" should be deleted
    And the order state "order_state_2nd" shouldn't be deleted

  Scenario: Updating the name in one language keeps the other languages
    When I update the order state "order_state_1st" with the following details:
      | name[fr-FR]     | Le 1er statut modifié     |
    Then the order state "order_state_1st" should have the following details:
      | name[en-US]     | The 1st Order State       |
      | name[fr-FR]     | Le 1er statut modifié     |

# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s customer_service --tags customer-management
@restore-all-tables-before-feature
@customer-management
Feature: Customer service

  Scenario: Add customer thread
    When I add new customer thread "thread1" with following properties:
      | message    | test message |
    Then customer thread "thread1" should have the latest message "test message"

  Scenario: Response to thread
    When I respond to customer thread "thread1" with following properties:
      | reply_message    | test message2 |
    Then customer thread "thread1" should have the latest message "test message2"
    And customer thread "thread1" should be closed

  Scenario: Response to thread attributed to a given employee without an employee in the context
    Given the employee of the context is referenced as "employee1"
    And the legacy context has no employee
    When I try to respond to customer thread "thread1" as employee "employee1" with following properties:
      | reply_message    | reply from the Admin API |
    Then customer thread "thread1" should have the latest message "reply from the Admin API"
    And the latest message of customer thread "thread1" should be from employee "employee1"

  Scenario: Response to thread attributed to an unknown employee is refused
    Given the legacy context has no employee
    When I try to respond to customer thread "thread1" as employee "unknown_employee" with following properties:
      | reply_message    | reply from a ghost |
    Then I should get an error that the employee was not found
    And customer thread "thread1" should have the latest message "reply from the Admin API"

  Scenario: Response to thread without any employee is refused
    Given the legacy context has no employee
    When I try to respond to customer thread "thread1" with following properties:
      | reply_message    | reply from nobody |
    Then I should get an error that the reply needs an employee
    And customer thread "thread1" should have the latest message "reply from the Admin API"

  Scenario: Response to an unknown thread is refused
    When I try to respond to customer thread "unknown_thread" with following properties:
      | reply_message    | lost reply |
    Then I should get an error that the customer thread was not found

  Scenario: Forward a thread as the employee of the context
    Given the employee of the context is referenced as "employee1"
    When I try to forward customer thread "thread1" to email "someone@example.com" with comment "forwarded from the back office"
    Then the latest message of customer thread "thread1" should contain "someone@example.com"
    And the latest message of customer thread "thread1" should contain "forwarded from the back office"
    And the latest message of customer thread "thread1" should be from employee "employee1"

  Scenario: Forward a thread as a given employee without an employee in the context
    Given the employee of the context is referenced as "employee1"
    And the legacy context has no employee
    When I try to forward customer thread "thread1" to email "someone@example.com" with comment "forwarded to an email" as employee "employee1"
    Then the latest message of customer thread "thread1" should contain "forwarded to an email"
    And the latest message of customer thread "thread1" should be from employee "employee1"
    When I try to forward customer thread "thread1" to employee "employee1" with comment "forwarded to an employee" as employee "employee1"
    Then the latest message of customer thread "thread1" should contain "forwarded to an employee"
    And the latest message of customer thread "thread1" should be from employee "employee1"

  Scenario: Forward a thread from or to an unknown employee is refused
    Given the employee of the context is referenced as "employee1"
    When I try to forward customer thread "thread1" to email "someone@example.com" with comment "forwarded by a ghost" as employee "unknown_employee"
    Then I should get an error that the employee was not found
    When I try to forward customer thread "thread1" to employee "unknown_employee" with comment "forwarded to a ghost" as employee "employee1"
    Then I should get an error that the employee was not found
    And the latest message of customer thread "thread1" should contain "forwarded to an employee"

  Scenario: Forward a thread without any employee is refused
    Given the legacy context has no employee
    When I try to forward customer thread "thread1" to email "someone@example.com" with comment "forwarded by nobody"
    Then I should get an error that the forward needs an employee
    And the latest message of customer thread "thread1" should contain "forwarded to an employee"

  Scenario: Forward an unknown thread is refused
    When I try to forward customer thread "unknown_thread" to email "someone@example.com" with comment "lost forward"
    Then I should get an error that the customer thread was not found

  Scenario: Update thread status to open
    When I update thread "thread1" status to open
    Then customer thread "thread1" should be open

  Scenario: I delete thread
    When I delete thread "thread1"
    Then thread "thread1" should be deleted

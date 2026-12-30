# ./vendor/bin/behat -c tests/Integration/Behaviour/behat.yml -s profile --tags profile-management
@profile-management
Feature: Manage profiles from BO
  As a BO user
  I need to be able to add edit delete profiles

  Background:
    Given language "language_en" with locale "en-US" exists
    And language "language_fr" with locale "fr-FR" exists

  Scenario: I can add and edit a profile
    When I add a profile "test_profile" with following information:
      | name[en-US] | Test Profile |
      | name[fr-FR] | Profil Test  |
    Then profile "test_profile" should have the following information:
      | name[en-US] | Test Profile                         |
      | name[fr-FR] | Profil Test                          |
      | avatarUrl   | http://localhost/img/pr/default.jpg  |
    When I edit a profile "test_profile" with following information:
      | name[en-US] | Test Profile edited |
      | name[fr-FR] | Profil Test édité   |
    Then profile "test_profile" should have the following information:
      | name[en-US] | Test Profile edited                  |
      | name[fr-FR] | Profil Test édité                    |
      | avatarUrl   | http://localhost/img/pr/default.jpg  |
    # A language that is not provided keeps its name
    When I edit a profile "test_profile" with following information:
      | name[en-US] | Test Profile in English |
    Then profile "test_profile" should have the following information:
      | name[en-US] | Test Profile in English |
      | name[fr-FR] | Profil Test édité       |
    When I edit a profile "test_profile" with following information:
      | name[fr-FR] | Profil Test en français |
    Then profile "test_profile" should have the following information:
      | name[en-US] | Test Profile in English |
      | name[fr-FR] | Profil Test en français |
    When I delete profile "test_profile"
    Then profile "test_profile" cannot be found

  Scenario: I can add and edit the avatar of a profile
    When I add a profile "profile_with_avatar" with following information:
      | name[en-US] | With avatar |
      | name[fr-FR] | Avec avatar |
      | avatar      | logo.jpg    |
    Then profile "profile_with_avatar" should have its own avatar
    When I delete profile "profile_with_avatar"
    And I add a profile "profile_without_avatar" with following information:
      | name[en-US] | No avatar   |
      | name[fr-FR] | Sans avatar |
    Then profile "profile_without_avatar" should not have its own avatar
    # The avatar can be edited alone
    When I edit a profile "profile_without_avatar" with following information:
      | avatar | logo.jpg |
    Then profile "profile_without_avatar" should have its own avatar
    And profile "profile_without_avatar" should have the following information:
      | name[en-US] | No avatar   |
      | name[fr-FR] | Sans avatar |
    When I delete profile "profile_without_avatar"

  Scenario: An invalid avatar is refused before the profile is saved
    When I add a profile "invalid_profile" with following information:
      | name[en-US] | Invalid avatar     |
      | name[fr-FR] | Avatar invalide    |
      | avatar      | test_text_file.txt |
    Then I should get an error that the avatar is not a valid image
    And there should be 0 profiles named "Invalid avatar"
    When I add a profile "valid_profile" with following information:
      | name[en-US] | Valid name |
      | name[fr-FR] | Nom valide |
    And I edit a profile "valid_profile" with following information:
      | name[en-US] | Edited name        |
      | name[fr-FR] | Nom modifié        |
      | avatar      | test_text_file.txt |
    Then I should get an error that the avatar is not a valid image
    And there should be 1 profile named "Valid name"
    When I delete profile "valid_profile"

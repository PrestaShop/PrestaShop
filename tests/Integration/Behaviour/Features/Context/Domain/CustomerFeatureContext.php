<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Configuration;
use Customer;
use Exception;
use Group;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\AddCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\DeleteCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\EditCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\SendCustomerWelcomeEmailCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\SetPrivateNoteAboutCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\SetRequiredFieldsForCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Command\TransformGuestToCustomerCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Exception\CustomerWelcomeEmailConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\GetRequiredFieldsForCustomer;
use PrestaShop\PrestaShop\Core\Domain\Customer\Query\SearchCustomers;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerDeleteMethod;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\CustomerId;
use PrestaShop\PrestaShop\Core\Group\Provider\DefaultGroupsProviderInterface;
use PrestaShop\PrestaShop\Core\Security\OpenSsl\OpenSSL;
use PrestaShop\PrestaShop\Core\Security\PasswordGenerator;
use PrestaShop\PrestaShop\Core\Security\ResetPasswordTokenManager;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\CommonFeatureContext;
use Tests\Integration\Behaviour\Features\Context\SharedStorage;

class CustomerFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * Random integer representing group id which should never exist in test database
     */
    private const NON_EXISTING_GROUP_ID = 74011211;

    /**
     * Random integer representing customer id which should never exist in test database
     */
    private const NON_EXISTING_CUSTOMER_ID = 8120552;

    /**
     * @Given /^"(Partner offers)" is "(required|not required)"$/
     *
     * @Then /^"(Partner offers)" should be "(required|not required)"$/
     */
    public function validateRequiredFieldStatus($requiredField, $status)
    {
        $requiredFieldName = $this->getRequiredFieldName($requiredField);
        $isRequired = $status === 'required';

        $requiredFields = $this->getQueryBus()->handle(new GetRequiredFieldsForCustomer());

        if ($isRequired && !in_array($requiredFieldName, $requiredFields, true)) {
            throw new RuntimeException(sprintf('"%s" was expected to be required customer field.', $requiredField));
        }

        if (!$isRequired && in_array($requiredFieldName, $requiredFields, true)) {
            throw new RuntimeException(sprintf('"%s" was not expected to be required customer field.', $requiredField));
        }
    }

    /**
     * @Given /^I specify "(Partner offers)" to be "(required|not required)"$/
     */
    public function specifyRequiredField($requiredField, $status)
    {
        $requiredFieldName = $this->getRequiredFieldName($requiredField);
        $isRequired = $status === 'required';

        $requiredFields = $isRequired ? [$requiredFieldName] : [];

        $this->getSharedStorage()->set('customer_required_fields', $requiredFields);
    }

    /**
     * @When I save required fields for customer
     */
    public function saveSpecifiedRequiredFields()
    {
        $requiredFields = $this->getSharedStorage()->get('customer_required_fields');

        $this->getCommandBus()->handle(new SetRequiredFieldsForCustomerCommand($requiredFields));
    }

    /**
     * @When I set :privateNote private note about customer :reference
     */
    public function setPrivateNoteAboutCustomer($privateNote, $reference)
    {
        $customerId = $this->getSharedStorage()->get($reference);

        $this->getCommandBus()->handle(new SetPrivateNoteAboutCustomerCommand((int) $customerId, $privateNote));
    }

    /**
     * @param string $requiredField
     *
     * @return string
     */
    private function getRequiredFieldName($requiredField)
    {
        $requiredCustomerFields = [
            'Partner offers' => 'optin',
        ];

        return $requiredCustomerFields[$requiredField];
    }

    /**
     * @When /^I create customer "(.+)" with following details:$/
     *
     * @param string $customerReference
     * @param TableNode $table
     *
     * @throws Exception
     */
    public function createCustomerUsingCommand(string $customerReference, TableNode $table)
    {
        $data = $table->getRowsHash();

        $commandBus = $this->getCommandBus();

        /** @var DefaultGroupsProviderInterface $groupProvider */
        $groupProvider = CommonFeatureContext::getContainer()->get('prestashop.adapter.group.provider.default_groups_provider');
        $defaultGroups = $groupProvider->getGroups();

        $mandatoryFields = [
            'firstName',
            'lastName',
            'email',
        ];
        foreach ($mandatoryFields as $mandatoryField) {
            if (!array_key_exists($mandatoryField, $data)) {
                throw new Exception(sprintf('Mandatory property %s for customer has not been provided', $mandatoryField));
            }
        }
        if (!array_key_exists('password', $data) && empty($data['isGuest'])) {
            throw new Exception('Password must be provided, if creating a registered customer');
        }

        // Apply minor differences for guests
        if (!empty($data['isGuest'])) {
            $password = (new PasswordGenerator(new OpenSSL()))->generatePassword(16, 'RANDOM');
            $defaultGroupId = $defaultGroups->getGuestsGroup()->getId();
            $groupIds = [$defaultGroups->getGuestsGroup()->getId()];
        } else {
            $password = $data['password'];
            $defaultGroupId = $data['defaultGroupId'] ?? $defaultGroups->getCustomersGroup()->getId();
            $groupIds = $data['groupIds'] ?? [$defaultGroups->getCustomersGroup()->getId()];
        }

        $command = new AddCustomerCommand(
            $data['firstName'],
            $data['lastName'],
            $data['email'],
            $password,
            $defaultGroupId,
            $groupIds,
            isset($data['shopId']) ? $data['shopId'] : 0,
            isset($data['genderId']) ? (int) $data['genderId'] : null,
            isset($data['isEnabled']) ? $data['isEnabled'] : true,
            isset($data['isPartnerOffersSubscribed']) ? $data['isPartnerOffersSubscribed'] : false,
            isset($data['birthday']) ? $data['birthday'] : null,
            isset($data['isGuest']) ? $data['isGuest'] : false
        );

        if (Configuration::get('PS_B2B_ENABLE')) {
            $command->setCompanyName($data['companyName']);
        }

        /** @var CustomerId $id */
        $id = $commandBus->handle($command);
        SharedStorage::getStorage()->set($customerReference, $id->getValue());
    }

    /**
     * @Given customer :reference does not exist
     *
     * @param string $reference
     */
    public function setNonExistingCustomerReference(string $reference): void
    {
        if ($this->getSharedStorage()->exists($reference) && $this->getSharedStorage()->get($reference)) {
            throw new RuntimeException(sprintf('Expected that customer "%s" should not exist', $reference));
        }

        $this->getSharedStorage()->set($reference, self::NON_EXISTING_CUSTOMER_ID);
    }

    /**
     * @Then I should get error that customer was not found
     */
    public function assertCustomerNotFound(): void
    {
        $this->assertLastErrorIs(CustomerNotFoundException::class);
    }

    /**
     * @Given customer :customerReference has been deleted
     */
    public function deleteCustomer(string $customerReference): void
    {
        $this->getCommandBus()->handle(new DeleteCustomerCommand(
            $this->referenceToId($customerReference),
            CustomerDeleteMethod::DENY_CUSTOMER_REGISTRATION,
        ));
    }

    /**
     * @When I send the password setup link to customer :customerReference
     */
    public function sendPasswordSetupLink(string $customerReference): void
    {
        $this->getMailDevClient()->deleteAllEmails();

        try {
            $this->getCommandBus()->handle(new SendCustomerWelcomeEmailCommand($this->referenceToId($customerReference)));
        } catch (CustomerException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I transform guest :customerReference into a customer
     */
    public function transformGuestIntoCustomer(string $customerReference): void
    {
        $this->getMailDevClient()->deleteAllEmails();

        $this->getCommandBus()->handle(new TransformGuestToCustomerCommand($this->referenceToId($customerReference)));
    }

    /**
     * @Given customer :customerReference has the valid reset password token :token
     */
    public function setResetPasswordToken(string $customerReference, string $token): void
    {
        $customer = new Customer($this->referenceToId($customerReference));
        $customer->reset_password_token = (new ResetPasswordTokenManager())->hash($token);
        $customer->reset_password_validity = date('Y-m-d H:i:s', strtotime('+1 hour'));

        Assert::assertTrue($customer->update());
    }

    /**
     * @Then customer :customerReference should not have a reset password token
     */
    public function assertCustomerHasNoResetPasswordToken(string $customerReference): void
    {
        $customer = new Customer($this->referenceToId($customerReference));

        Assert::assertEmpty($customer->reset_password_token);
    }

    /**
     * @Then customer :customerReference should have a valid reset password token
     */
    public function assertCustomerHasValidResetPasswordToken(string $customerReference): void
    {
        $customer = new Customer($this->referenceToId($customerReference));

        Assert::assertTrue($customer->hasRecentResetPasswordToken());
        Assert::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $customer->reset_password_token);
    }

    /**
     * @Then the reset password token :token of customer :customerReference should be :validity
     */
    public function assertResetPasswordTokenValidity(string $token, string $customerReference, string $validity): void
    {
        $customer = new Customer($this->referenceToId($customerReference));

        Assert::assertSame('valid' === $validity, $customer->isValidResetPasswordToken($token));
    }

    /**
     * @Then customer :customerReference should receive the password setup email with their reset password token
     */
    public function assertPasswordSetupEmailReceived(string $customerReference): void
    {
        $this->assertEmailWithResetPasswordLinkReceived($customerReference, 'Set up your password');
    }

    /**
     * @Then customer :customerReference should receive the guest conversion email with their reset password token
     */
    public function assertGuestConversionEmailReceived(string $customerReference): void
    {
        $this->assertEmailWithResetPasswordLinkReceived($customerReference, 'Your guest account has been transformed into a customer account');
    }

    private function assertEmailWithResetPasswordLinkReceived(string $customerReference, string $subject): void
    {
        $customer = new Customer($this->referenceToId($customerReference));

        $emails = $this->getMailDevClient()->waitForEmails(1);
        Assert::assertCount(1, $emails);
        $email = $emails[0];
        Assert::assertStringContainsString($subject, $email['subject']);
        Assert::assertSame($customer->email, $email['to'][0]['address']);

        if (!preg_match('#https?://\S+reset_token=\S+#', $email['text'], $matches)) {
            throw new RuntimeException('Password setup URL not found in email body');
        }
        $url = $matches[0];
        Assert::assertStringContainsString($url, $email['html']);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        Assert::assertSame($customer->secure_key, $query['token'] ?? null);
        Assert::assertSame((string) $customer->id, $query['id_customer'] ?? null);
        Assert::assertTrue($customer->isValidResetPasswordToken($query['reset_token'] ?? ''));
    }

    /**
     * @Then /^I should get an error that the password setup link cannot be sent to an? (guest|deleted|inactive) customer$/
     */
    public function assertLastErrorIsIneligibleForPasswordSetupLink(string $reason): void
    {
        $errorCodes = [
            'guest' => CustomerWelcomeEmailConstraintException::GUEST_CUSTOMER,
            'deleted' => CustomerWelcomeEmailConstraintException::DELETED_CUSTOMER,
            'inactive' => CustomerWelcomeEmailConstraintException::INACTIVE_CUSTOMER,
        ];

        $this->assertLastErrorIs(CustomerWelcomeEmailConstraintException::class, $errorCodes[$reason]);
    }

    /**
     * @Given group :groupReference named :name exists
     *
     * @param string $groupReference
     * @param string $name
     */
    public function assertGroupExists(string $groupReference, string $name): void
    {
        $group = Group::searchByName($name);
        if (!$group) {
            throw new RuntimeException(sprintf('Group "%s" does not exist', $groupReference));
        }

        $this->getSharedStorage()->set($groupReference, (int) $group['id_group']);
    }

    /**
     * @Given group :reference does not exist
     *
     * @param string $reference
     */
    public function setNonExistingGroupReference(string $reference): void
    {
        if ($this->getSharedStorage()->exists($reference) && $this->getSharedStorage()->get($reference)) {
            throw new RuntimeException(sprintf('Expected that group "%s" should not exist', $reference));
        }

        $this->getSharedStorage()->set($reference, self::NON_EXISTING_GROUP_ID);
    }

    /**
     * @Then I should get error that group was not found
     */
    public function assertGroupNotFound(): void
    {
        $this->assertLastErrorIs(GroupNotFoundException::class);
    }

    /**
     * @Transform table:firstName,lastName,email,birthday
     * @Transform table:firstName,lastName,email,birthday,companyName
     *
     * @param TableNode $customersTable
     *
     * @return array
     */
    public function transformCustomers(TableNode $customersTable): array
    {
        return $customersTable->getHash();
    }

    /**
     * @When I disable customer :customerReference
     */
    public function disableCustomer(string $customerReference): void
    {
        $command = new EditCustomerCommand($this->getSharedStorage()->get($customerReference));
        $command->setIsEnabled(false);
        $this->getCommandBus()->handle($command);

        Customer::resetStaticCache();
    }

    /**
     * @When I search for the phrases :searchPhrases I should get the following results:
     *
     * @param string $searchPhrases
     * @param array $expectedCustomers
     */
    public function assertFoundCustomers(string $searchPhrases, array $expectedCustomers): void
    {
        $foundCustomers = $this->getQueryBus()->handle(new SearchCustomers(explode(' ', $searchPhrases)));
        $isB2BEnabled = Configuration::get('PS_B2B_ENABLE');

        foreach ($expectedCustomers as $currentExpectedCustomer) {
            $wasCurrentExpectedCustomerFound = false;
            foreach ($foundCustomers as $currentFoundCustomer) {
                if ($currentExpectedCustomer['email'] === $currentFoundCustomer['email']) {
                    $wasCurrentExpectedCustomerFound = true;

                    Assert::assertEquals(
                        $currentExpectedCustomer['firstName'],
                        $currentFoundCustomer['firstname'],
                        sprintf(
                            'Expected and found customers\'s first names don\'t match (%s and %s)',
                            $currentExpectedCustomer['firstName'],
                            $currentFoundCustomer['firstname']
                        )
                    );

                    Assert::assertEquals(
                        $currentExpectedCustomer['lastName'],
                        $currentFoundCustomer['lastname'],
                        sprintf(
                            'Expected and found customers\'s last names don\'t match (%s and %s)',
                            $currentExpectedCustomer['lastName'],
                            $currentFoundCustomer['lastname']
                        )
                    );

                    Assert::assertEquals(
                        $currentExpectedCustomer['birthday'],
                        $currentFoundCustomer['birthday'],
                        sprintf(
                            'Expected and found customers\'s birthdays don\'t match (%s and %s)',
                            $currentExpectedCustomer['birthday'],
                            $currentFoundCustomer['birthday']
                        )
                    );

                    if (!$isB2BEnabled) {
                        if (isset($currentExpectedCustomer['companyName'])
                            || isset($currentFoundCustomer['company'])
                        ) {
                            throw new RuntimeException(
                                'Company name isn\'t expected when B2B mode is disabled'
                            );
                        }
                    } else {
                        Assert::assertEquals(
                            $currentExpectedCustomer['companyName'],
                            $currentFoundCustomer['company'],
                            sprintf(
                                'Expected and found customers\'s companies don\'t match (%s and %s)',
                                $currentExpectedCustomer['companyName'],
                                $currentFoundCustomer['company']
                            )
                        );
                    }
                }
            }
            if (!$wasCurrentExpectedCustomerFound) {
                throw new RuntimeException(sprintf(
                    'Expected customer with email %s was not found',
                    $currentExpectedCustomer['email']
                ));
            }
        }
    }

    /**
     * @When I search for the phrases :searchPhrases I should not get any results
     *
     * @param string $searchPhrases
     */
    public function assertNoCustomersWasFound(string $searchPhrases): void
    {
        $foundCustomers = $this->getQueryBus()->handle(new SearchCustomers(explode(' ', $searchPhrases)));
        Assert::assertEmpty($foundCustomers);
    }
}

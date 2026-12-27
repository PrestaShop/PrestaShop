<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Configuration;
use Context;
use Employee;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\AddEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\BulkDeleteEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\BulkUpdateEmployeeStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\DeleteEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\EditEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\ResetEmployeePasswordCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\SendEmployeePasswordResetEmailCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\ToggleEmployeeStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\AdminEmployeeException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Query\GetEmployeeForEditing;
use PrestaShop\PrestaShop\Core\Domain\Employee\QueryResult\EditableEmployee;
use PrestaShop\PrestaShop\Core\Domain\Employee\ValueObject\EmployeeId;
use PrestaShop\PrestaShop\Core\Domain\Language\Exception\LanguageNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Tab\Exception\TabNotFoundException;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\LanguageChoiceProvider;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\ProfileChoiceProvider;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\TabChoiceProvider;
use PrestaShopBundle\Entity\Repository\EmployeeRepository;
use Profile;
use RuntimeException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Matcher\UrlMatcherInterface;
use Tab;
use Tests\Integration\Behaviour\Features\Context\CommonFeatureContext;
use Tests\Integration\Behaviour\Features\Context\SharedStorage;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;

class EmployeeFeatureContext extends AbstractDomainFeatureContext
{
    private const MIN_PASSWORD_LENGTH = 1;
    private const MAX_PASSWORD_LENGTH = 72;
    private const MIN_PASSWORD_SCORE = 1;

    private ?Employee $contextEmployee = null;

    /**
     * @Given I Add new employee :employeeReference to shop :shopReference with the following details:
     *
     * @param string $employeeReference
     * @param string $shopReference
     * @param TableNode $table
     */
    public function addNewEmployeeToShopWithTheFollowingDetails(
        string $employeeReference,
        string $shopReference,
        TableNode $table
    ) {
        $testCaseData = $table->getRowsHash();

        $data = $this->mapDataWithSelectedValues($testCaseData, $shopReference);
        $this->addEmployee($employeeReference, $data);
    }

    /**
     * @When I add new employee :employeeReference to shop :shopReference setting the unknown :field id :id with the following details:
     */
    public function addEmployeeWithUnknownReference(string $employeeReference, string $shopReference, string $field, int $id, TableNode $table): void
    {
        $data = $this->mapDataWithSelectedValues($table->getRowsHash(), $shopReference);
        match ($field) {
            'default page' => $data['defaultPageId'] = $id,
            'language' => $data['languageId'] = $id,
            'profile' => $data['profileId'] = $id,
            'shop' => $data['shopAssociation'] = [$id],
            default => throw new RuntimeException('Field not handled'),
        };

        $this->addEmployee($employeeReference, $data);
    }

    /**
     * @Then there is no employee with email :employeeEmail
     */
    public function assertNoEmployeeWithEmail(string $employeeEmail): void
    {
        Assert::assertFalse(Employee::employeeExists($employeeEmail));
    }

    private function addEmployee(string $employeeReference, array $data): void
    {
        try {
            /** @var EmployeeId $employeeIdObject */
            $employeeIdObject = $this->getCommandBus()->handle(new AddEmployeeCommand(
                $data['firstName'],
                $data['lastName'],
                $data['email'],
                $data['plainPassword'],
                $data['defaultPageId'],
                $data['languageId'],
                $data['active'],
                $data['profileId'],
                $data['shopAssociation'],
                false, // has enable gravatar
                self::MIN_PASSWORD_LENGTH,
                self::MAX_PASSWORD_LENGTH,
                self::MIN_PASSWORD_SCORE
            ));

            SharedStorage::getStorage()->set($employeeReference, $employeeIdObject->getValue());
        } catch (EmployeeException|LanguageNotFoundException|ProfileNotFoundException|ShopNotFoundException|TabNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Given I edit employee :employeeReference with the following details:
     *
     * @param string $employeeReference
     * @param TableNode $table
     */
    public function editEmployeeToShopWithTheFollowingDetails(string $employeeReference, TableNode $table): void
    {
        $tableData = $table->getRowsHash();

        $data = $this->mapDataWithSelectedValues($tableData, $tableData['Associated shops'] ?? null);

        $command = new EditEmployeeCommand($this->referenceToId($employeeReference));

        if (isset($data['firstName'])) {
            $command->setFirstName($data['firstName']);
        }
        if (isset($data['lastName'])) {
            $command->setLastName($data['lastName']);
        }
        if (isset($data['email'])) {
            $command->setEmail($data['email']);
        }
        if (isset($data['plainPassword'])) {
            $command->setPlainPassword($data['plainPassword'], self::MIN_PASSWORD_LENGTH, self::MAX_PASSWORD_LENGTH, self::MIN_PASSWORD_SCORE);
        }
        if (isset($data['defaultPageId'])) {
            $command->setDefaultPageId($data['defaultPageId']);
        }
        if (isset($data['languageId'])) {
            $command->setLanguageId($data['languageId']);
        }
        if (isset($data['profileId'])) {
            $command->setProfileId($data['profileId']);
        }
        if (isset($data['shopAssociation'])) {
            $command->setShopAssociation($data['shopAssociation']);
        }
        if (isset($data['active'])) {
            $command->setActive($data['active']);
        }

        $this->handleEditCommand($command);
    }

    /**
     * @When I edit employee :employeeReference setting the unknown :field id :id
     */
    public function editEmployeeWithUnknownReference(string $employeeReference, string $field, int $id): void
    {
        $command = new EditEmployeeCommand($this->referenceToId($employeeReference));
        match ($field) {
            'default page' => $command->setDefaultPageId($id),
            'language' => $command->setLanguageId($id),
            'profile' => $command->setProfileId($id),
            'shop' => $command->setShopAssociation([$id]),
            default => throw new RuntimeException('Field not handled'),
        };

        $this->handleEditCommand($command);
    }

    /**
     * Resolved without the choice providers, which depend on the employee in the context
     *
     * @When I edit employee :employeeReference setting the profile :profileName and the default page :tabClassName
     */
    public function editEmployeeProfileAndDefaultPage(string $employeeReference, string $profileName, string $tabClassName): void
    {
        $profileIds = array_column(Profile::getProfiles((int) Configuration::get('PS_LANG_DEFAULT')), 'id_profile', 'name');
        Assert::assertArrayHasKey($profileName, $profileIds);

        $command = new EditEmployeeCommand($this->referenceToId($employeeReference));
        $command->setProfileId((int) $profileIds[$profileName]);
        $command->setDefaultPageId((int) Tab::getIdFromClassName($tabClassName));

        $this->handleEditCommand($command);
    }

    /**
     * @Then I should get an error that the referenced :entity does not exist
     */
    public function assertLastErrorIsReferenceNotFound(string $entity): void
    {
        $this->assertLastErrorIs(match ($entity) {
            'language' => LanguageNotFoundException::class,
            'profile' => ProfileNotFoundException::class,
            'shop' => ShopNotFoundException::class,
            'tab' => TabNotFoundException::class,
            default => throw new RuntimeException('Entity not handled'),
        });
    }

    /**
     * @Then I should get an error that only a super admin can change a super admin
     */
    public function assertLastErrorIsSuperAdminOnly(): void
    {
        $this->assertLastErrorIs(AdminEmployeeException::class, AdminEmployeeException::CANNOT_MANAGE_SUPER_ADMIN);
    }

    private function handleEditCommand(EditEmployeeCommand $command): void
    {
        try {
            $this->getCommandBus()->handle($command);
        } catch (EmployeeException|LanguageNotFoundException|ProfileNotFoundException|ShopNotFoundException|TabNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get an error indicating that employee field :employeeField is invalid
     */
    public function assertEmployeeConstraint(string $employeeField): void
    {
        $errorCode = match ($employeeField) {
            'homepage' => EmployeeConstraintException::INVALID_HOMEPAGE,
            default => throw new RuntimeException('Field not handled'),
        };
        $this->assertLastErrorIs(EmployeeConstraintException::class, $errorCode);
    }

    /**
     * @When I delete the employee :employeeReference
     */
    public function deleteEmployee(string $employeeReference): void
    {
        try {
            $this->getCommandBus()->handle(new DeleteEmployeeCommand($this->referenceToId($employeeReference)));
        } catch (EmployeeException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete the employees :employeeReferences
     */
    public function bulkDeleteEmployee(string $employeeReferences): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteEmployeeCommand($this->referencesToIds($employeeReferences)));
        } catch (EmployeeException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then employee :employeeReference does not exist
     */
    public function assertEmployeeNotFound(string $employeeReference): void
    {
        $caughtException = null;
        try {
            $this->getCommandBus()->handle(new GetEmployeeForEditing($this->referenceToId($employeeReference)));
        } catch (EmployeeNotFoundException $e) {
            $caughtException = $e;
        }
        Assert::assertInstanceOf(EmployeeNotFoundException::class, $caughtException);
    }

    /**
     * @Then employee :employeeReference should have the following details:
     */
    public function assertEmployeeDetails(string $employeeReference, TableNode $table): void
    {
        $tableData = $table->getRowsHash();
        $data = $this->mapDataWithSelectedValues($tableData, $tableData['Associated shops'] ?? null);

        /** @var EditableEmployee $employeeDetails */
        $employeeDetails = $this->getCommandBus()->handle(new GetEmployeeForEditing($this->referenceToId($employeeReference)));
        if (isset($data['firstName'])) {
            Assert::assertEquals($data['firstName'], $employeeDetails->getFirstName()->getValue());
        }
        if (isset($data['lastName'])) {
            Assert::assertEquals($data['lastName'], $employeeDetails->getLastName()->getValue());
        }
        if (isset($data['email'])) {
            Assert::assertEquals($data['email'], $employeeDetails->getEmail()->getValue());
        }
        if (isset($data['profileId'])) {
            Assert::assertEquals($data['profileId'], $employeeDetails->getProfileId());
        }
        if (isset($data['shopAssociation'])) {
            Assert::assertEquals($data['shopAssociation'], $employeeDetails->getShopAssociation());
        }
        if (isset($data['active'])) {
            Assert::assertEquals($data['active'], $employeeDetails->isActive());
        }
        if (isset($data['languageId'])) {
            Assert::assertEquals($data['languageId'], $employeeDetails->getLanguageId());
        }
        if (isset($data['defaultPageId'])) {
            Assert::assertEquals($data['defaultPageId'], $employeeDetails->getDefaultPageId());
        }
        if (isset($data['password'])) {
            $this->checkPassword($data['password'], $employeeReference);
        }
    }

    /**
     * @Given there is no employee in the legacy context
     */
    public function removeContextEmployee(): void
    {
        // Like the Admin API and the CLI, restored after the scenario
        $this->contextEmployee ??= Context::getContext()->employee;
        Context::getContext()->employee = null;
    }

    /**
     * @Given the employee :employeeReference is the employee of the legacy context
     */
    public function setContextEmployee(string $employeeReference): void
    {
        // Restored after the scenario, like the removal above
        $this->contextEmployee ??= Context::getContext()->employee;
        Context::getContext()->employee = new Employee((int) $this->getSharedStorage()->get($employeeReference));
    }

    /**
     * @AfterScenario
     */
    public function restoreContextEmployee(): void
    {
        if (null !== $this->contextEmployee) {
            Context::getContext()->employee = $this->contextEmployee;
            $this->contextEmployee = null;
        }
    }

    /**
     * @Then I should get an error that the employee does not exist
     */
    public function assertLastErrorIsEmployeeNotFound(): void
    {
        $this->assertLastErrorIs(EmployeeNotFoundException::class);
    }

    /**
     * @Given the employee with email :employeeEmail is referenced as :employeeReference
     */
    public function referenceEmployeeByEmail(string $employeeEmail, string $employeeReference): void
    {
        $employee = (new Employee())->getByEmail($employeeEmail);
        Assert::assertNotFalse($employee, sprintf('No employee with email "%s".', $employeeEmail));
        $this->getSharedStorage()->set($employeeReference, (int) $employee->id);
    }

    /**
     * @Then I should get an error that the only SuperAdmin of the shop cannot be changed
     */
    public function assertLastErrorIsOnlySuperAdmin(): void
    {
        $this->assertLastErrorIs(AdminEmployeeException::class, AdminEmployeeException::CANNOT_CHANGE_LAST_ADMIN);
    }

    /**
     * @When I toggle employee status for :employeeReference
     */
    public function toggleEmployeeStatus(string $employeeReference): void
    {
        try {
            $this->getCommandBus()->handle(new ToggleEmployeeStatusCommand($this->referenceToId($employeeReference)));
        } catch (EmployeeException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When /^I bulk (enable|disable) employees "(.+)"$/
     */
    public function bulkToggleEmployeeStatus(bool $enable, string $employeeReferences): void
    {
        try {
            $this->getCommandBus()->handle(new BulkUpdateEmployeeStatusCommand($this->referencesToIds($employeeReferences), $enable));
        } catch (EmployeeException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I send password reset email to :employeeEmail and reference the token as :tokenReference
     */
    public function sendPasswordReset(string $employeeEmail, string $tokenReference): void
    {
        // Clean emails stored by maildev before running the command
        $mailDevClient = $this->getMailDevClient();
        $mailDevClient->deleteAllEmails();

        $this->getCommandBus()->handle(new SendEmployeePasswordResetEmailCommand($employeeEmail));

        $emails = $mailDevClient->waitForEmails(1);
        Assert::assertCount(1, $emails);
        $resetEmail = $emails[0];
        Assert::assertStringContainsString('Your new password', $resetEmail['subject']);
        Assert::assertEquals($employeeEmail, $resetEmail['to'][0]['address']);

        if (!preg_match('#/reset-password/([^\s"\'<]+)#', $resetEmail['text'], $matches)) {
            throw new RuntimeException('Reset URL not found in email body');
        }
        $resetToken = $matches[1];
        Assert::assertNotEmpty($resetToken);
        Assert::assertStringContainsString('/reset-password/' . $resetToken, $resetEmail['html']);

        /** @var UrlMatcherInterface $router */
        $router = CommonFeatureContext::getContainer()->get('router');
        $matchedRoute = $router->match('/reset-password/' . $resetToken);
        Assert::assertEquals('admin_reset_password', $matchedRoute['_route']);

        $this->getSharedStorage()->set($tokenReference, $resetToken);
    }

    /**
     * @Then I can use token :tokenReference to set new password as :newPassword
     */
    public function resetEmployeePasswordByToken(string $tokenReference, string $newPassword): void
    {
        $this->getCommandBus()->handle(new ResetEmployeePasswordCommand(
            $this->getSharedStorage()->get($tokenReference),
            $newPassword,
        ));
    }

    /**
     * @param array $testCaseData
     * @param ?string $shopReference
     *
     * @return array
     */
    private function mapDataWithSelectedValues(array $testCaseData, ?string $shopReference = null): array
    {
        $data = [];

        if (isset($testCaseData['First name'])) {
            $data['firstName'] = $testCaseData['First name'];
        }
        if (isset($testCaseData['Last name'])) {
            $data['lastName'] = $testCaseData['Last name'];
        }
        if (isset($testCaseData['Email address'])) {
            $data['email'] = $testCaseData['Email address'];
        }
        if (isset($testCaseData['Password'])) {
            $data['plainPassword'] = $testCaseData['Password'];
        }

        if (isset($testCaseData['Default page'])) {
            /** @var TabChoiceProvider $tabChoiceProvider */
            $tabChoiceProvider = $this->getContainer()->get('prestashop.core.form.choice_provider.accessible_tab');
            $availableDefaultPageChoices = $tabChoiceProvider->getChoices();
            $pageId = null;
            foreach ($availableDefaultPageChoices as $pageName => $page) {
                if (is_array($page)) {
                    foreach ($page as $subPageName => $subPageId) {
                        if ($subPageName === $testCaseData['Default page']) {
                            $pageId = $subPageId;
                            break 2;
                        }
                    }
                } elseif ($pageName === $testCaseData['Default page']) {
                    $pageId = $page;
                    break;
                }
            }
            $data['defaultPageId'] = $pageId;
        }

        if (isset($testCaseData['Language'])) {
            /** @var LanguageChoiceProvider $languageChoiceProvider */
            $languageChoiceProvider = $this->getContainer()->get('prestashop.core.form.choice_provider.all_languages');
            $availableLanguages = $languageChoiceProvider->getChoices();
            $data['languageId'] = $availableLanguages[$testCaseData['Language']];
        }

        if (isset($testCaseData['Permission profile'])) {
            /** @var ProfileChoiceProvider $profileChoiceProvider */
            $profileChoiceProvider = $this->getContainer()->get('prestashop.core.form.choice_provider.profile');
            $availablePermissionProfiles = $profileChoiceProvider->getChoices();
            $data['profileId'] = $availablePermissionProfiles[$testCaseData['Permission profile']];
        }

        if (isset($testCaseData['Shop association'])) {
            $data['shopAssociation'] = $this->referencesToIds($testCaseData['Shop association']);
        } elseif (!empty($shopReference)) {
            /** @var array $shopAssociation */
            $shopAssociation = [
                SharedStorage::getStorage()->get($shopReference),
            ];
            $data['shopAssociation'] = $shopAssociation;
        }

        if (isset($testCaseData['Active'])) {
            $data['active'] = PrimitiveUtils::castStringBooleanIntoBoolean($testCaseData['Active']);
        }

        return $data;
    }

    private function checkPassword(string $password, string $employeeReference): void
    {
        $employeeRepository = $this->getContainer()->get(EmployeeRepository::class);
        $employee = $employeeRepository->find($this->referenceToId($employeeReference));

        // Similar validation as in CheckCredentialsListener
        /** @var PasswordHasherFactoryInterface $passwordFactory */
        $passwordFactory = $this->getContainer()->get('test_password_hasher_factory');
        Assert::assertTrue($passwordFactory->getPasswordHasher($employee)->verify($employee->getPassword(), $password));
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Profile\Employee\CommandHandler;

use Employee;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Crypto\Hashing;
use PrestaShop\PrestaShop\Core\Domain\Employee\Command\EditEmployeeCommand;
use PrestaShop\PrestaShop\Core\Domain\Employee\CommandHandler\EditEmployeeHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Employee\EmployeeImageUploaderInterface;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmailAlreadyUsedException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\InvalidProfileException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\MissingShopAssociationException;
use PrestaShop\PrestaShop\Core\Employee\Access\ProfileAccessCheckerInterface;
use PrestaShop\PrestaShop\Core\Employee\ContextEmployeeProviderInterface;
use Shop;

/**
 * Handles command which edits employee using legacy object model
 *
 * @internal
 */
#[AsCommandHandler]
final class EditEmployeeHandler extends AbstractEmployeeHandler implements EditEmployeeHandlerInterface
{
    /**
     * @var Hashing
     */
    private $hashing;

    /**
     * @var ProfileAccessCheckerInterface
     */
    private $profileAccessChecker;

    /**
     * @var ContextEmployeeProviderInterface
     */
    private $contextEmployeeProvider;

    /**
     * @var LegacyContext
     */
    private $legacyContext;

    /**
     * @var EmployeeImageUploaderInterface
     */
    private $imageUploader;

    /**
     * @param Hashing $hashing
     * @param ProfileAccessCheckerInterface $profileAccessChecker
     * @param ContextEmployeeProviderInterface $contextEmployeeProvider
     * @param LegacyContext $legacyContext
     * @param EmployeeImageUploaderInterface $imageUploader
     */
    public function __construct(
        Hashing $hashing,
        ProfileAccessCheckerInterface $profileAccessChecker,
        ContextEmployeeProviderInterface $contextEmployeeProvider,
        LegacyContext $legacyContext,
        EmployeeImageUploaderInterface $imageUploader
    ) {
        $this->hashing = $hashing;
        $this->profileAccessChecker = $profileAccessChecker;
        $this->contextEmployeeProvider = $contextEmployeeProvider;
        $this->legacyContext = $legacyContext;
        $this->imageUploader = $imageUploader;
    }

    /**
     * {@inheritdoc}
     */
    public function handle(EditEmployeeCommand $command)
    {
        $employee = new Employee($command->getEmployeeId()->getValue());
        $this->assertEmployeeWasFoundById($command->getEmployeeId(), $employee);

        if (null !== $command->getProfileId()) {
            $canAccessProfile = $this->profileAccessChecker->canEmployeeAccessProfile(
                $this->contextEmployeeProvider->getId(),
                (int) $command->getProfileId()
            );

            if (!$canAccessProfile) {
                throw new InvalidProfileException('You cannot access the provided profile.');
            }
        }

        if (null !== $command->getEmail()) {
            $this->assertEmailIsNotAlreadyUsed($employee, $command->getEmail()->getValue());
        }
        $this->assertHomepageIsAccessible($command->getDefaultPageId() ?: ((int) $employee->default_tab), $command->getProfileId() ?: ((int) $employee->id_profile));

        $this->updateEmployeeWithCommandData($employee, $command);

        if (null !== $command->getUploadedAvatarPath()) {
            $this->imageUploader->upload((int) $employee->id, $command->getUploadedAvatarPath());
        }

        if (null !== $command->getPlainPassword() && $employee->id == $this->contextEmployeeProvider->getId()) {
            $this->updatePasswordInCookie($employee);
        }
    }

    /**
     * Update employee object model with data from employee edit command.
     *
     * @param Employee $employee
     * @param EditEmployeeCommand $command
     *
     * @throws EmployeeException
     */
    private function updateEmployeeWithCommandData(Employee $employee, EditEmployeeCommand $command)
    {
        // Only the fields set on the command are updated, the others keep their value
        if (null !== $command->getFirstName()) {
            $employee->firstname = $command->getFirstName()->getValue();
        }
        if (null !== $command->getLastName()) {
            $employee->lastname = $command->getLastName()->getValue();
        }
        if (null !== $command->getEmail()) {
            $employee->email = $command->getEmail()->getValue();
        }
        if (null !== $command->getDefaultPageId()) {
            $employee->default_tab = $command->getDefaultPageId();
        }
        if (null !== $command->getLanguageId()) {
            $employee->id_lang = $command->getLanguageId();
        }
        $employee->id_last_order = $employee->getLastElementsForNotify('order');
        $employee->id_last_customer_message = $employee->getLastElementsForNotify('customer_message');
        $employee->id_last_customer = $employee->getLastElementsForNotify('customer');
        if (null !== $command->hasEnabledGravatar()) {
            $employee->has_enabled_gravatar = $command->hasEnabledGravatar();
        }

        // Allow changing profile and active status only when editing not own account.
        if ((int) $employee->id !== $this->contextEmployeeProvider->getId()) {
            // Like the status toggle and the deletion: the only SuperAdmin of the shop stays an enabled SuperAdmin
            if (false === $command->isActive()
                || (null !== $command->getProfileId() && EmployeeContext::SUPER_ADMIN_PROFILE_ID !== (int) $command->getProfileId())
            ) {
                $this->assertEmployeeIsNotTheOnlyAdminInShop($employee);
            }
            if (null !== $command->getProfileId()) {
                $employee->id_profile = $command->getProfileId();
            }
            if (null !== $command->isActive()) {
                $employee->active = $command->isActive();
            }
        }

        $shopAssociation = $command->getShopAssociation();

        if (null !== $shopAssociation && !$employee->isSuperAdmin() && empty($shopAssociation)) {
            throw new MissingShopAssociationException('Employee must be associated to at least one shop.');
        }

        if (null !== $command->getPlainPassword()) {
            $employee->passwd = $this->hashing->hash($command->getPlainPassword()->getValue());
        }

        if (false === $employee->update()) {
            throw new EmployeeException(sprintf('Cannot update employee with id "%s"', $employee->id));
        }

        if ($employee->isSuperAdmin()) {
            $shopAssociation = array_values(Shop::getShops(false, null, true));
        }

        // Allow changing shop association only when editing not own account.
        if (null !== $shopAssociation && $employee->id != $this->contextEmployeeProvider->getId()) {
            $this->associateWithShops($employee, $shopAssociation);
        }
    }

    /**
     * @param Employee $employee
     * @param string $email
     *
     * @throws EmailAlreadyUsedException
     */
    private function assertEmailIsNotAlreadyUsed(Employee $employee, $email)
    {
        // Don't count own email as usage.
        if ($employee->email === $email) {
            return;
        }

        if (Employee::employeeExists($email)) {
            throw new EmailAlreadyUsedException($email, 'An account already exists for this email address');
        }
    }

    /**
     * Update employee password in cookie.
     *
     * @param Employee $employee
     */
    private function updatePasswordInCookie(Employee $employee)
    {
        $this->legacyContext->getContext()->cookie->passwd = $employee->passwd;
        $this->legacyContext->getContext()->employee->passwd = $employee->passwd;
        $this->legacyContext->getContext()->cookie->write();
    }
}

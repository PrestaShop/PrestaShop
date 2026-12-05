<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Security\Admin;

use DateInterval;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnexpectedResultException;
use Mail;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Crypto\Hashing;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShopBundle\Entity\Employee\Employee;
use PrestaShopBundle\Entity\Repository\EmployeeRepository;
use PrestaShopBundle\Routing\AdminUrlGenerator;
use PrestaShopBundle\Security\Admin\Exception\PasswordResetTemporarilyBlockedException;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmployeePasswordResetter
{
    public function __construct(
        private readonly EmployeeRepository $employeeRepository,
        private readonly ConfigurationInterface $configuration,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly Hashing $hashing,
        private readonly string $cookieKey,
    ) {
    }

    /**
     * @throws PasswordResetTemporarilyBlockedException
     * @throws EmployeeNotFoundException
     * @throws RuntimeException
     */
    public function sendResetEmail(string $email): void
    {
        try {
            /** @var Employee|null $employee */
            $employee = $this->employeeRepository->loadEmployeeByIdentifier($email);
        } catch (UnexpectedResultException) {
            throw new EmployeeNotFoundException(null, sprintf('Employee with email "%s" does not exist.', $email));
        }

        if (empty($employee)) {
            throw new EmployeeNotFoundException(null, sprintf('Employee with email "%s" does not exist.', $email));
        }

        $this->checkLastPasswordGeneration($employee);
        $this->updateEmployeeResetData($employee);

        $this->doSendResetEmail($employee);
    }

    public function getEmployeeByValidResetPasswordToken(string $resetPasswordToken): ?Employee
    {
        try {
            /** @var Employee|null $employee */
            $employee = $this->employeeRepository->findOneBy(['resetPasswordToken' => $resetPasswordToken]);
        } catch (UnexpectedResultException) {
            return null;
        }

        if (!empty($employee)
            && $employee->hasValidResetPasswordToken()
            && hash_equals((string) $employee->getResetPasswordToken(), (string) $resetPasswordToken)) {
            return $employee;
        }

        return null;
    }

    /**
     * @throws EmployeeConstraintException when the new password is longer than what the hash reads
     */
    public function resetPassword(Employee $employee, string $newPassword): void
    {
        if ($this->hashing->isPasswordTooLong($newPassword)) {
            throw new EmployeeConstraintException(sprintf('Employee password cannot be longer than %d bytes', Hashing::MAX_PASSWORD_LENGTH_IN_BYTES), EmployeeConstraintException::INVALID_PASSWORD);
        }

        $employee
            ->setResetPasswordValidity(null)
            ->setResetPasswordToken(null)
            ->setPassword($this->hashing->hash($newPassword, $this->cookieKey))
            ->setPasswordLastGeneration(new DateTime())
        ;
        $this->entityManager->flush();

        $params = [
            '{email}' => $employee->getEmail(),
            '{lastname}' => $employee->getLastName(),
            '{firstname}' => $employee->getFirstName(),
        ];
        $employeeName = $this->translator->trans('%firstname% %lastname%', [
            '%firstname%' => $employee->getFirstName(),
            '%lastname%' => $employee->getLastName(),
        ], 'Admin.Global');

        Mail::Send(
            $employee->getDefaultLanguage()->getId(),
            'password',
            $this->translator->trans('Your new password', [], 'Emails.Subject', $employee->getDefaultLanguage()->getLocale()),
            $params,
            $employee->getEmail(),
            $employeeName,
        );
    }

    private function checkLastPasswordGeneration(Employee $employee): void
    {
        // If the employee reset his password recently he needs to wait a minimum of time
        $passwordResetInterval = (int) ($this->configuration->get('PS_PASSWD_TIME_BACK') ?: 360);
        if ($employee->getPasswordLastGeneration()->add(DateInterval::createFromDateString($passwordResetInterval . 'minutes'))->getTimestamp() > time()) {
            throw new PasswordResetTemporarilyBlockedException();
        }
    }

    private function doSendResetEmail(Employee $employee): void
    {
        $resetUrl = $this->adminUrlGenerator->generateAdminUrl('/reset-password/' . $employee->getResetPasswordToken());

        $params = [
            '{email}' => $employee->getEmail(),
            '{lastname}' => $employee->getLastName(),
            '{firstname}' => $employee->getFirstName(),
            '{url}' => $resetUrl,
        ];
        $employeeName = $this->translator->trans('%firstname% %lastname%', [
            '%firstname%' => $employee->getFirstName(),
            '%lastname%' => $employee->getLastName(),
        ], 'Admin.Global');

        $mailSent = Mail::Send(
            $employee->getDefaultLanguage()->getId(),
            'password_query',
            $this->translator->trans('Your new password', [], 'Emails.Subject', $employee->getDefaultLanguage()->getLocale()),
            $params,
            $employee->getEmail(),
            $employeeName,
        );

        if (!$mailSent) {
            throw new RuntimeException('Unable to send reset email.');
        }
    }

    private function updateEmployeeResetData(Employee $employee): void
    {
        $validityDuration = (int) ($this->configuration->get('PS_PASSWD_RESET_VALIDITY') ?: 1440);
        $employee
            ->setResetPasswordToken(bin2hex(random_bytes(20)))
            ->setResetPasswordValidity((new DateTime())->add(DateInterval::createFromDateString($validityDuration . 'min')))
        ;
        $this->entityManager->flush();
    }
}

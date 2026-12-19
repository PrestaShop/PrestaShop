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
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeNotFoundException;
use PrestaShop\PrestaShop\Core\Security\ResetPasswordTokenManager;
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
        private readonly ResetPasswordTokenManager $resetPasswordTokenManager,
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
        $this->doSendResetEmail($employee, $this->updateEmployeeResetData($employee));
    }

    public function getEmployeeByValidResetPasswordToken(string $resetPasswordToken): ?Employee
    {
        try {
            /** @var Employee|null $employee */
            $employee = $this->employeeRepository->findOneBy([
                'resetPasswordToken' => $this->resetPasswordTokenManager->hash($resetPasswordToken),
            ]);
        } catch (UnexpectedResultException) {
            return null;
        }

        if (!empty($employee)
            && $employee->hasValidResetPasswordToken()
            && $this->resetPasswordTokenManager->matches($resetPasswordToken, $employee->getResetPasswordToken())) {
            return $employee;
        }

        return null;
    }

    public function resetPassword(Employee $employee, string $newPassword): void
    {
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

    private function doSendResetEmail(Employee $employee, string $resetPasswordToken): void
    {
        $resetUrl = $this->adminUrlGenerator->generateAdminUrl('/reset-password/' . $resetPasswordToken);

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

    /**
     * @return string the token to send: only its hash is stored
     */
    private function updateEmployeeResetData(Employee $employee): string
    {
        $resetPasswordToken = $this->resetPasswordTokenManager->generateToken();
        $validityDuration = (int) ($this->configuration->get('PS_PASSWD_RESET_VALIDITY') ?: 1440);
        $employee
            ->setResetPasswordToken($this->resetPasswordTokenManager->hash($resetPasswordToken))
            ->setResetPasswordValidity((new DateTime())->add(DateInterval::createFromDateString($validityDuration . 'min')))
        ;
        $this->entityManager->flush();

        return $resetPasswordToken;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Customer;
use Employee;
use PHPUnit\Framework\TestCase;

/**
 * A password reset token is random: it cannot be rebuilt from the time of the request and data
 * the requester may know, such as the customer id and secure key.
 * Only its hash is stored: what can be read from the object is not enough to reset the password.
 */
class ResetPasswordTokenTest extends TestCase
{
    public function testCustomerTokenIsRandomAndNotDerivedFromTheSecureKey(): void
    {
        $customer = new Customer();
        $customer->id = 42;
        $customer->secure_key = md5('known to the attacker');

        $now = time();
        $firstToken = $customer->stampResetPasswordToken();
        $secondToken = $customer->stampResetPasswordToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $firstToken);
        $this->assertNotSame($firstToken, $secondToken);
        for ($time = $now - 2; $time <= $now + 2; ++$time) {
            $this->assertNotSame(sha1($time . $customer->id . '-' . $customer->secure_key), $firstToken);
        }
    }

    public function testEmployeeTokenIsRandom(): void
    {
        $employee = new Employee();
        $employee->id = 42;

        $firstToken = $employee->stampResetPasswordToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $firstToken);
        $this->assertNotSame($firstToken, $employee->stampResetPasswordToken());
    }

    /**
     * @dataProvider provideAccounts
     */
    public function testOnlyTheHashOfTheTokenIsStored(Customer|Employee $account): void
    {
        $token = $account->stampResetPasswordToken();

        $this->assertSame(hash('sha256', $token), $account->reset_password_token);
        $this->assertTrue($account->isValidResetPasswordToken($token));
        $this->assertFalse($account->isValidResetPasswordToken($account->reset_password_token));
        $this->assertTrue($account->validateField('reset_password_token', $account->reset_password_token));
    }

    /**
     * @dataProvider provideAccounts
     */
    public function testANewTokenReplacesThePreviousOne(Customer|Employee $account): void
    {
        $firstToken = $account->stampResetPasswordToken();
        $secondToken = $account->stampResetPasswordToken();

        $this->assertFalse($account->isValidResetPasswordToken($firstToken));
        $this->assertTrue($account->isValidResetPasswordToken($secondToken));
    }

    /**
     * @dataProvider provideAccounts
     */
    public function testAnExpiredOrRemovedTokenIsRefused(Customer|Employee $account): void
    {
        $token = $account->stampResetPasswordToken();
        $account->reset_password_validity = date('Y-m-d H:i:s', strtotime('-1 minute'));
        $this->assertFalse($account->isValidResetPasswordToken($token));

        $token = $account->stampResetPasswordToken();
        $account->removeResetPasswordToken();
        $this->assertFalse($account->isValidResetPasswordToken($token));
        $this->assertFalse($account->isValidResetPasswordToken(''));
    }

    /**
     * @dataProvider provideAccounts
     */
    public function testATokenStoredInPlainTextBeforeHashingIsRefusedButStillSavable(Customer|Employee $account): void
    {
        $legacyToken = bin2hex(random_bytes(20));
        $account->reset_password_token = $legacyToken;
        $account->reset_password_validity = date('Y-m-d H:i:s', strtotime('+1 hour'));

        $this->assertFalse($account->isValidResetPasswordToken($legacyToken));
        $this->assertTrue($account->validateField('reset_password_token', $legacyToken));
    }

    /**
     * @dataProvider provideAccounts
     */
    public function testResetFieldsAreHiddenFromTheWebservice(Customer|Employee $account): void
    {
        $webserviceParameters = $account->getWebserviceParameters();

        $this->assertContains('reset_password_token', $webserviceParameters['hidden_fields']);
        $this->assertContains('reset_password_validity', $webserviceParameters['hidden_fields']);
    }

    public function testTheDeprecatedPasswordLinkArgumentOfTheWelcomeEmailStampsANewToken(): void
    {
        $customer = new Customer(1);
        $previousToken = $customer->stampResetPasswordToken();
        $this->assertTrue($customer->update());

        try {
            @$customer->sendWelcomeEmail(1, true);

            $storedCustomer = new Customer(1);
            $this->assertTrue($storedCustomer->hasRecentResetPasswordToken());
            $this->assertFalse($storedCustomer->isValidResetPasswordToken($previousToken));
        } finally {
            $customer->removeResetPasswordToken();
            $customer->update();
        }
    }

    public static function provideAccounts(): iterable
    {
        yield 'customer' => [new Customer()];
        yield 'employee' => [new Employee()];
    }
}

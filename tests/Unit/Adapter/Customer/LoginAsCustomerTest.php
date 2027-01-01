<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Customer;

use Customer;
use PhpEncryption;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Customer\LoginAsCustomer;

final class LoginAsCustomerTest extends TestCase
{
    private Customer $customer;
    private LoginAsCustomer&MockObject $login;

    protected function setUp(): void
    {
        // Set up a customer in shop 3
        $this->customer = $this->createMock(Customer::class);
        $this->customer->id = 42;
        $this->customer->id_shop = 3;
        $this->customer->secure_key = 'customer-key';
        $this->login = $this->createPartialMock(LoginAsCustomer::class, ['getEligibleCustomer']);
    }

    public function testLoginTokenIsValidOnlyInTheCustomersShop(): void
    {
        // Verify the frontoffice and the employee who opened the account
        $this->login->expects($this->once())->method('getEligibleCustomer')->with(42)->willReturn($this->customer);
        $token = $this->login->createToken($this->customer, 7);
        self::assertNull($this->login->validateToken($token, 4));
        self::assertSame(['customer' => $this->customer, 'id_employee' => 7], $this->login->validateToken($token, 3));
    }

    #[DataProvider('provideInvalidTokenPayloads')]
    public function testRejectsInvalidTimestampOrPurpose(int $timestampOffset, string $purpose): void
    {
        // Encrypt a payload with one invalid field
        $token = (new PhpEncryption(_NEW_COOKIE_KEY_))->encrypt(json_encode([
            'purpose' => $purpose,
            'id_customer' => $this->customer->id,
            'id_employee' => 7,
            'id_shop' => $this->customer->id_shop,
            'secure_key' => $this->customer->secure_key,
            'timestamp' => time() + $timestampOffset,
        ], JSON_THROW_ON_ERROR));

        // Reject the payload before looking up the customer
        $this->login->expects($this->never())->method('getEligibleCustomer');
        self::assertNull($this->login->validateToken($token, 3));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function provideInvalidTokenPayloads(): array
    {
        return [
            'expired at 30 seconds' => [-30, 'login_as_customer'],
            'future timestamp' => [60, 'login_as_customer'],
            'wrong purpose' => [0, 'reset_password'],
        ];
    }

    public function testRejectsTokenAfterCustomerSecureKeyChanges(): void
    {
        // Change the account key after issuing the token
        $token = $this->login->createToken($this->customer, 7);
        $this->customer->secure_key = 'new-customer-key';

        // Validate the token against the current account
        $this->login->expects($this->once())->method('getEligibleCustomer')->with(42)->willReturn($this->customer);
        self::assertNull($this->login->validateToken($token, 3));
    }

    public function testRejectsTamperedToken(): void
    {
        // Change one hexadecimal digit in the authentication tag
        $token = $this->login->createToken($this->customer, 7);
        $token[-1] = '0' === $token[-1] ? '1' : '0';

        // Reject the token before looking up the customer
        $this->login->expects($this->never())->method('getEligibleCustomer');
        self::assertNull($this->login->validateToken($token, 3));
    }
}

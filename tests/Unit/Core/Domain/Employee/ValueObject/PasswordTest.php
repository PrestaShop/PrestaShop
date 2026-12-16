<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Employee\ValueObject;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\EmployeeConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Employee\ValueObject\Password;

class PasswordTest extends TestCase
{
    /**
     * @dataProvider getValidPasswords
     */
    public function testItCreatesNewPassword(string $passwordValue, int $minLength, int $maxLength): void
    {
        $password = new Password($passwordValue, $minLength, $maxLength, 0);

        $this->assertSame($passwordValue, $password->getValue());
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function getValidPasswords(): iterable
    {
        yield '8 characters' => ['password', 8, 72];
        yield '72 characters in 72 bytes' => [str_repeat('a', 72), 8, 72];
        yield '36 characters in 72 bytes' => [str_repeat('é', 36), 8, 72];
        yield '8 characters in 16 bytes, when the policy allows 8 characters' => [str_repeat('é', 8), 8, 8];
    }

    /**
     * @dataProvider getTooShortOrTooLongPasswords
     */
    public function testItThrowsExceptionWhenCreatingTooShortOrTooLongPassword(string $passwordValue, int $minLength, int $maxLength): void
    {
        $this->expectException(EmployeeConstraintException::class);
        $this->expectExceptionCode(EmployeeConstraintException::INVALID_PASSWORD);

        new Password($passwordValue, $minLength, $maxLength, 0);
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function getTooShortOrTooLongPasswords(): iterable
    {
        yield '7 characters' => ['passwor', 8, 72];
        yield '7 characters in 14 bytes' => [str_repeat('é', 7), 8, 72];
        yield '73 characters' => [str_repeat('a', 73), 8, 72];
        yield '9 characters, when the policy allows 8 characters' => ['passwords', 8, 8];
        yield '37 characters in 74 bytes' => [str_repeat('é', 37), 8, 72];
        yield '73 bytes, when the policy allows 100 characters' => [str_repeat('a', 73), 8, 100];
    }
}

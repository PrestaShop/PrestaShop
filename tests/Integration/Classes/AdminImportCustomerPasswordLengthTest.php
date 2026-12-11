<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use AdminImportController;
use Context;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * PASSWORD_BCRYPT ignores what comes after the first 72 bytes of a password, so the customer import
 * reports a row with a longer password instead of hashing its beginning only.
 */
class AdminImportCustomerPasswordLengthTest extends KernelTestCase
{
    /**
     * @dataProvider getPasswords
     */
    public function testCustomerPasswordLength(string $password, array $expectedErrors): void
    {
        self::bootKernel();

        // The constructor needs a back office request, so only set what the import of a row reads.
        $controller = (new ReflectionClass(AdminImportController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($controller, 'container'))->setValue($controller, self::getContainer());
        (new ReflectionProperty($controller, 'translator'))->setValue($controller, Context::getContext()->getTranslator());
        $controller->multiple_value_separator = ',';

        $row = [
            'email' => 'import-password-length@example.com',
            'passwd' => $password,
            'firstname' => 'John',
            'lastname' => 'Doe',
            'id_shop' => '1',
        ];
        // Validate the row only, nothing is saved
        (new ReflectionMethod($controller, 'customerImportOne'))->invoke($controller, $row, 1, 1, false, false, true);

        $this->assertSame($expectedErrors, $controller->errors);
    }

    public static function getPasswords(): iterable
    {
        $tooLong = [
            'Email address import-password-length@example.com (ID: null) cannot be validated.',
            'Password is too long. Maximum length: 72',
        ];

        yield '37 characters in 74 bytes' => [str_repeat('é', 37), $tooLong];
        yield '56 characters in 102 bytes' => ['Съешь же ещё этих мягких французских булок, да выпей чаю', $tooLong];
        yield '36 characters in 72 bytes' => [str_repeat('é', 36), []];
        yield '72 characters in 72 bytes' => [str_repeat('Kw8-Pr4-Z', 8), []];
    }
}

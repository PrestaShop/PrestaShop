<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\Crypto;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Crypto\Hashing;

class HashingTest extends TestCase
{
    public function testSimpleCheckHashMd5()
    {
        $hashing = new Hashing();
        $salt = '2349123849231-4123';

        $this->assertTrue($hashing->checkHash('123', md5($salt . '123'), $salt));
        $this->assertFalse($hashing->checkHash('23', md5($salt . '123'), $salt));
    }

    public function testSimpleEncrypt()
    {
        $hashing = new Hashing();
        $salt = '2349123849231-4123';

        $this->assertIsString($hashing->hash('123', $salt));
    }

    public function testSimpleFirstHash()
    {
        $hashing = new Hashing();
        $salt = '2349123849231-4123';

        $this->assertTrue($hashing->isFirstHash('123', $hashing->hash('123', $salt), $salt));
        $this->assertFalse($hashing->isFirstHash('123', md5('123'), $salt));
    }

    /**
     * @dataProvider getPasswords
     */
    public function testIsPasswordTooLong(string $password, bool $expected): void
    {
        $this->assertSame($expected, (new Hashing())->isPasswordTooLong($password));
    }

    public static function getPasswords(): iterable
    {
        yield '72 characters in 72 bytes' => [str_repeat('Kw8-Pr4-Z', 8), false];
        yield '73 characters in 73 bytes' => [str_repeat('Kw8-Pr4-Z', 8) . 't', true];
        yield '36 characters in 72 bytes' => [str_repeat('é', 36), false];
        yield '37 characters in 74 bytes' => [str_repeat('é', 37), true];
        yield '56 characters in 102 bytes' => ['Съешь же ещё этих мягких французских булок, да выпей чаю', true];
    }
}

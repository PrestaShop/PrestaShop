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

    public function testBcryptHashStillVerifies()
    {
        $hashing = new Hashing();
        $salt = '2349123849231-4123';
        $bcryptHash = password_hash('123', PASSWORD_BCRYPT);

        $this->assertTrue($hashing->checkHash('123', $bcryptHash, $salt));
        $this->assertFalse($hashing->checkHash('23', $bcryptHash, $salt));
        // With Argon2id available bcrypt is no longer the first method, so
        // the hash is rehashed at login; without it bcrypt stays first.
        $this->assertSame(!defined('PASSWORD_ARGON2ID'), $hashing->isFirstHash('123', $bcryptHash, $salt));
    }

    public function testNewHashesUseArgon2idWhenAvailable()
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('PHP was not compiled with Argon2 support.');
        }

        $hashing = new Hashing();
        $salt = '2349123849231-4123';
        $hash = $hashing->hash('123', $salt);

        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue($hashing->checkHash('123', $hash, $salt));
        $this->assertFalse($hashing->checkHash('23', $hash, $salt));
        $this->assertTrue($hashing->isFirstHash('123', $hash, $salt));
    }

    public function testEmptyHashNeverVerifies()
    {
        $hashing = new Hashing();

        $this->assertFalse($hashing->checkHash('123', '', 'salt'));
        $this->assertFalse($hashing->checkHash('wrongPassword', '', 'salt'));
    }
}

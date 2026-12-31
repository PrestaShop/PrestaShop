<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use PhpEncryption;
use PHPUnit\Framework\TestCase;
use Tests\Resources\classes\TestCookie;

class CookieTest extends TestCase
{
    /**
     * @dataProvider checksumProvider
     */
    public function testContentIsOnlyKeptWhenTheChecksumMatches(callable $getChecksum, bool $expected): void
    {
        $cookie = new class() extends TestCookie {
            public function load(callable $getChecksum): void
            {
                $content = 'test_key|test_value¤';
                $checksum = $getChecksum(hash('sha256', $this->_salt . $content));
                if ($checksum !== null) {
                    $content .= 'checksum|' . $checksum;
                }

                $_COOKIE[$this->_name] = (new PhpEncryption(_NEW_COOKIE_KEY_))->encrypt($content);
                $this->update();
                unset($_COOKIE[$this->_name]);
            }

            protected function encryptAndSetCookie($cookie = null)
            {
                return true;
            }
        };

        $cookie->load($getChecksum);

        $this->assertSame($expected, isset($cookie->test_key));
    }

    public static function checksumProvider(): iterable
    {
        yield 'right checksum' => [static fn (string $checksum) => $checksum, true];
        yield 'wrong checksum' => [static fn (string $checksum) => strrev($checksum), false];
        yield 'empty checksum' => [static fn (string $checksum) => '', false];
        yield 'missing checksum' => [static fn (string $checksum) => null, false];
    }
}

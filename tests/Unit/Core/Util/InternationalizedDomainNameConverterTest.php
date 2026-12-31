<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Util\InternationalizedDomainNameConverter;

final class InternationalizedDomainNameConverterTest extends TestCase
{
    /**
     * @dataProvider provideEmails
     */
    public function testEmailToUtf8(string $email, string $expected): void
    {
        $converter = new InternationalizedDomainNameConverter();

        $this->assertSame($expected, $converter->emailToUtf8($email));
    }

    public static function provideEmails(): iterable
    {
        yield 'punycode domain' => ['email@xn--e1aybc.xn--p1ai', 'email@тест.рф'];
        yield 'ascii domain' => ['email@example.com', 'email@example.com'];
        yield 'no at sign' => ['email', 'email'];
        yield 'two at signs' => ['a@b@example.com', 'a@b@example.com'];
        yield 'empty domain' => ['email@', 'email@'];
        yield 'at sign only' => ['@', '@'];
    }
}

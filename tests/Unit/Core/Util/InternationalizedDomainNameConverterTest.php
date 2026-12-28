<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Util\InternationalizedDomainNameConverter;

class InternationalizedDomainNameConverterTest extends TestCase
{
    /**
     * @dataProvider provideEmails
     */
    public function testEmailToUtf8(string $email, string $expected): void
    {
        $this->assertSame($expected, (new InternationalizedDomainNameConverter())->emailToUtf8($email));
    }

    public static function provideEmails(): iterable
    {
        yield 'ascii domain' => ['john@example.com', 'john@example.com'];
        yield 'punycode domain' => ['email@xn--e1aybc.xn--p1ai', 'email@тест.рф'];
        yield 'hyphens in third and fourth position' => ['john@ab--cd.com', 'john@ab--cd.com'];
        yield 'hyphens in a subdomain' => ['john@r3---sn.example.com', 'john@r3---sn.example.com'];
        yield 'no domain separator' => ['john', 'john'];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Mail;

use Mail;
use PHPUnit\Framework\TestCase;

class MailToPunycodeTest extends TestCase
{
    /**
     * @dataProvider provideEmails
     */
    public function testToPunycode(string $email, string $expected): void
    {
        $this->assertSame($expected, Mail::toPunycode($email));
    }

    public static function provideEmails(): iterable
    {
        yield 'ascii domain' => ['john@example.com', 'john@example.com'];
        yield 'unicode domain' => ['email@тест.рф', 'email@xn--e1aybc.xn--p1ai'];
        yield 'hyphens in third and fourth position' => ['john@ab--cd.com', 'john@ab--cd.com'];
        yield 'hyphens in a subdomain' => ['john@r3---sn.example.com', 'john@r3---sn.example.com'];
        yield 'no domain' => ['john@', 'john@'];
    }
}

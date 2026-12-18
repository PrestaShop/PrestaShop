<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * SMTP transport for the "None" encryption setting: it never upgrades the connection with STARTTLS.
 *
 * EsmtpTransport always sends STARTTLS when the server advertises it, and symfony/mailer 6.4 has no
 * option to turn that off (setAutoTls() only exists from 7.1), so the capability is hidden instead.
 */
final class UnencryptedEsmtpTransport extends EsmtpTransport
{
    public function __construct(string $host, int $port)
    {
        parent::__construct($host, $port, false);
    }

    public function executeCommand(string $command, array $codes): string
    {
        $response = parent::executeCommand($command, $codes);

        if (str_starts_with($command, 'EHLO ')) {
            $response = (string) preg_replace('/^\d{3}[ -]STARTTLS\b[^\r\n]*(\r\n|$)/mi', '', $response);
        }

        return $response;
    }
}

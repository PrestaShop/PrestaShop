<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Mail;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Mail\UnencryptedEsmtpTransport;
use ReflectionProperty;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

class UnencryptedEsmtpTransportTest extends TestCase
{
    private const GREETING = ['220 localhost ESMTP'];
    private const EHLO_WITH_STARTTLS = ['250-localhost', '250-STARTTLS', '250 SIZE 10240000'];

    public function testItDoesNotSendStarttlsWhenTheServerAdvertisesIt(): void
    {
        $stream = new ScriptedSocketStream(array_merge(self::GREETING, self::EHLO_WITH_STARTTLS));
        $transport = new UnencryptedEsmtpTransport('localhost', 25);
        $this->useStream($transport, $stream);

        $transport->start();

        $this->assertSame(['EHLO'], $stream->getSentCommands());
        $this->assertFalse($stream->hasStartedTls());
    }

    public function testItStillReadsTheOtherCapabilities(): void
    {
        $stream = new ScriptedSocketStream(array_merge(self::GREETING, ['250-localhost', '250 STARTTLS']));
        $transport = new UnencryptedEsmtpTransport('localhost', 25);
        $this->useStream($transport, $stream);

        $transport->start();

        $this->assertSame(['EHLO'], $stream->getSentCommands());
    }

    public function testTheDefaultTransportUpgradesTheSameConnection(): void
    {
        $stream = new ScriptedSocketStream(array_merge(
            self::GREETING,
            self::EHLO_WITH_STARTTLS,
            ['220 Ready to start TLS'],
            ['250-localhost', '250 SIZE 10240000']
        ));
        $transport = new EsmtpTransport('localhost', 25, false);
        $this->useStream($transport, $stream);

        $transport->start();

        $this->assertSame(['EHLO', 'STARTTLS', 'EHLO'], $stream->getSentCommands());
        $this->assertTrue($stream->hasStartedTls());
    }

    private function useStream(EsmtpTransport $transport, AbstractStream $stream): void
    {
        (new ReflectionProperty(SmtpTransport::class, 'stream'))->setValue($transport, $stream);
    }
}

/**
 * SocketStream is final, so this mimics the methods EsmtpTransport calls on it without opening a socket.
 */
final class ScriptedSocketStream extends AbstractStream
{
    /** @var string[] */
    private array $sentCommands = [];

    private bool $startedTls = false;

    /**
     * @param string[] $responses
     */
    public function __construct(private array $responses)
    {
    }

    public function initialize(): void
    {
    }

    public function terminate(): void
    {
    }

    public function write(string $bytes, bool $debug = true): void
    {
        $this->sentCommands[] = strtok($bytes, " \r\n");
    }

    public function readLine(): string
    {
        return array_shift($this->responses) . "\r\n";
    }

    public function isTLS(): bool
    {
        return $this->startedTls;
    }

    public function startTLS(): bool
    {
        return $this->startedTls = true;
    }

    /**
     * @return string[]
     */
    public function getSentCommands(): array
    {
        return $this->sentCommands;
    }

    public function hasStartedTls(): bool
    {
        return $this->startedTls;
    }

    protected function getReadConnectionDescription(): string
    {
        return 'scripted';
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\CustomerService\QueryHandler;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\Query\GetCustomerServiceSignature;
use PrestaShop\PrestaShop\Core\Domain\CustomerService\QueryHandler\GetCustomerServiceSignatureHandler;
use PrestaShop\PrestaShop\Core\Domain\Language\Exception\LanguageNotFoundException;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\Lang;

final class GetCustomerServiceSignatureHandlerTest extends TestCase
{
    private const LANGUAGE_ID = 1;
    private const UNKNOWN_LANGUAGE_ID = 99999;

    private ConfigurationInterface&MockObject $configuration;
    private LanguageRepositoryInterface&MockObject $languageRepository;
    private GetCustomerServiceSignatureHandler $handler;

    protected function setUp(): void
    {
        $this->configuration = $this->createMock(ConfigurationInterface::class);
        $this->languageRepository = $this->createMock(LanguageRepositoryInterface::class);
        $this->handler = new GetCustomerServiceSignatureHandler(
            $this->configuration,
            $this->languageRepository
        );
    }

    public function testUnknownLanguageThrowsLanguageNotFoundException(): void
    {
        $this->languageRepository
            ->expects($this->once())
            ->method('find')
            ->with(self::UNKNOWN_LANGUAGE_ID)
            ->willReturn(null);
        $this->configuration
            ->expects($this->never())
            ->method('get');

        $this->expectException(LanguageNotFoundException::class);

        $this->handler->handle(new GetCustomerServiceSignature(self::UNKNOWN_LANGUAGE_ID));
    }

    public function testKnownLanguageWithoutStoredSignatureReturnsEmptyString(): void
    {
        $this->mockExistingLanguage();
        $this->configuration
            ->expects($this->once())
            ->method('get')
            ->with('PS_CUSTOMER_SERVICE_SIGNATURE')
            ->willReturn([2 => 'Best regards']);

        $this->assertSame(
            '',
            $this->handler->handle(new GetCustomerServiceSignature(self::LANGUAGE_ID))
        );
    }

    public function testNonArraySignatureConfigurationReturnsEmptyString(): void
    {
        $this->mockExistingLanguage();
        $this->configuration
            ->expects($this->once())
            ->method('get')
            ->with('PS_CUSTOMER_SERVICE_SIGNATURE')
            ->willReturn(false);

        $this->assertSame(
            '',
            $this->handler->handle(new GetCustomerServiceSignature(self::LANGUAGE_ID))
        );
    }

    public function testStoredSignatureIsReturned(): void
    {
        $this->mockExistingLanguage();
        $this->configuration
            ->expects($this->once())
            ->method('get')
            ->with('PS_CUSTOMER_SERVICE_SIGNATURE')
            ->willReturn([self::LANGUAGE_ID => 'Best regards']);

        $this->assertSame(
            'Best regards',
            $this->handler->handle(new GetCustomerServiceSignature(self::LANGUAGE_ID))
        );
    }

    private function mockExistingLanguage(): void
    {
        $this->languageRepository
            ->expects($this->once())
            ->method('find')
            ->with(self::LANGUAGE_ID)
            ->willReturn(new Lang());
    }
}

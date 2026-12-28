<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Storage;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Storage\ShopPublicUrlGenerator;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Exception\InvalidArgumentException;

class ShopPublicUrlGeneratorTest extends TestCase
{
    private const SHOP_URLS = [
        1 => ['domain' => 'shop.test', 'domain_ssl' => 'secure.shop.test', 'physical_uri' => '/'],
        2 => ['domain' => 'second.test', 'domain_ssl' => 'second.test', 'physical_uri' => '/second/'],
    ];

    public function testTheUrlIsBuiltForTheGivenShop(): void
    {
        $generator = $this->createGenerator(fn () => $this->createShopContext(1), [1 => true, 2 => false]);

        $this->assertSame('http://second.test/second/img/p/1/1.jpg', $generator->generate('img/', 'p/1/1.jpg', 2));
        $this->assertSame('https://secure.shop.test/img/p/1/1.jpg', $generator->generate('img/', 'p/1/1.jpg', 1));
    }

    public function testTheShopOfTheContextIsUsedWithoutShop(): void
    {
        $generator = $this->createGenerator(fn () => $this->createShopContext(2), [2 => true]);

        $this->assertSame('https://second.test/second/files/modules/my_module/feed%20fr.xml', $generator->generate('files/modules/', 'my_module/feed%20fr.xml'));
    }

    public function testTheDefaultShopIsUsedWithoutSingleShopInContext(): void
    {
        $generator = $this->createGenerator(fn () => $this->createShopContext(null), [1 => true]);

        $this->assertSame('https://secure.shop.test/img/logo.png', $generator->generate('img/', 'logo.png'));
    }

    public function testTheDefaultShopIsUsedWhenTheShopContextCannotBeBuilt(): void
    {
        // ShopContext is a lazy service: it is built, and fails, on its first call
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isSingleShopContext')->willThrowException(new InvalidArgumentException('No shop constraint'));
        $generator = $this->createGenerator(fn () => $shopContext, [1 => false]);

        $this->assertSame('http://shop.test/img/logo.png', $generator->generate('img/', 'logo.png'));
    }

    public function testTheDefaultShopIsUsedWithoutShopContextNorLegacyShop(): void
    {
        $generator = $this->createGenerator(null, [1 => true]);

        $this->assertSame('https://secure.shop.test/img/logo.png', $generator->generate('img/', 'logo.png'));
    }

    /**
     * @param array<int, bool> $sslByShop
     */
    private function createGenerator(?Closure $shopContext, array $sslByShop): ShopPublicUrlGenerator
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createQueryBuilder')->willReturnCallback(fn () => new QueryBuilder($connection));
        $connection->method('executeQuery')->willReturnCallback(function (string $sql, array $params): Result {
            $this->assertStringContainsString('ps_shop_url', $sql);
            $result = $this->createMock(Result::class);
            $result->method('fetchAssociative')->willReturn(self::SHOP_URLS[$params['shopId']] ?? false);

            return $result;
        });

        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->method('get')->willReturnCallback(function (string $key, $default, ShopConstraint $shopConstraint) use ($sslByShop) {
            return match ($key) {
                'PS_SHOP_DEFAULT' => 1,
                'PS_SSL_ENABLED' => $sslByShop[$shopConstraint->getShopId()->getValue()] ?? false,
            };
        });

        return new ShopPublicUrlGenerator($connection, 'ps_', $configuration, $shopContext);
    }

    private function createShopContext(?int $shopId): ShopContext
    {
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isSingleShopContext')->willReturn($shopId !== null);
        $shopContext->method('getId')->willReturn($shopId ?? 0);

        return $shopContext;
    }
}

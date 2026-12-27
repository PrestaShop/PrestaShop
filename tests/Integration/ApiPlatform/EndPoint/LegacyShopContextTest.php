<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\ApiPlatform\EndPoint;

use Context;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Shop;
use Symfony\Component\HttpFoundation\Response;
use Tests\Resources\Resetter\ShopResetter;

/**
 * The legacy code called by an endpoint reads the shop from the legacy context, which must follow the shop
 * context parameters of the request.
 */
final class LegacyShopContextTest extends ApiTestCase
{
    private const DEFAULT_SHOP_ID = 1;
    private const UNKNOWN_ID = 999;

    private static int $defaultGroupId;
    private static int $secondShopId;
    private static int $secondGroupId;
    private static int $thirdShopId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::getContainer()->get(FeatureFlagManager::class)->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);

        self::$defaultGroupId = (int) Shop::getGroupFromShop(self::DEFAULT_SHOP_ID, true);
        self::$secondShopId = self::addShop('Legacy context shop 2', self::$defaultGroupId);
        self::$secondGroupId = self::addShopGroup('Legacy context group 2');
        self::$thirdShopId = self::addShop('Legacy context shop 3', self::$secondGroupId);
    }

    public static function tearDownAfterClass(): void
    {
        self::getContainer()->get(FeatureFlagManager::class)->disable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
        ShopResetter::resetShops();
        Context::getContext()->shop = new Shop(self::DEFAULT_SHOP_ID);

        parent::tearDownAfterClass();
    }

    public function testSingleShop(): void
    {
        $this->requestWithShopContext('shopId=' . self::$secondShopId);
        $this->assertLegacyShopContext(Shop::CONTEXT_SHOP, self::$secondShopId, [self::$secondShopId]);

        $this->requestWithShopContext('shopId=' . self::DEFAULT_SHOP_ID);
        $this->assertLegacyShopContext(Shop::CONTEXT_SHOP, self::DEFAULT_SHOP_ID, [self::DEFAULT_SHOP_ID]);
    }

    public function testShopGroup(): void
    {
        $this->requestWithShopContext('shopGroupId=' . self::$defaultGroupId);
        $this->assertLegacyShopContext(Shop::CONTEXT_GROUP, self::DEFAULT_SHOP_ID, [self::DEFAULT_SHOP_ID, self::$secondShopId]);

        $this->requestWithShopContext('shopGroupId=' . self::$secondGroupId);
        $this->assertLegacyShopContext(Shop::CONTEXT_GROUP, self::$thirdShopId, [self::$thirdShopId]);
    }

    public function testAllShops(): void
    {
        $this->requestWithShopContext('allShops=1');
        $this->assertLegacyShopContext(
            Shop::CONTEXT_ALL,
            self::DEFAULT_SHOP_ID,
            [self::DEFAULT_SHOP_ID, self::$secondShopId, self::$thirdShopId]
        );
    }

    /**
     * The legacy context has no equivalent for a list of shops: it targets one shop of the list.
     */
    public function testShopCollection(): void
    {
        $this->requestWithShopContext('shopIds=' . self::$thirdShopId . ',' . self::$secondShopId);
        $this->assertLegacyShopContext(Shop::CONTEXT_SHOP, self::$secondShopId, [self::$secondShopId]);
    }

    /**
     * An unknown shop or group is refused before the legacy context is built: the endpoint never runs with it.
     *
     * @dataProvider getUnknownShopContexts
     */
    public function testUnknownShopContext(string $shopContext, string $expectedDetail): void
    {
        $error = $this->getItem('/api-clients/infos?' . $shopContext, [], Response::HTTP_NOT_FOUND, ['auth_bearer' => $this->getBearerToken()]);
        $this->assertSame(Response::HTTP_NOT_FOUND, $error['status']);
        $this->assertStringContainsString($expectedDetail, $error['detail']);
    }

    public static function getUnknownShopContexts(): iterable
    {
        yield 'unknown shop' => ['shopId=' . self::UNKNOWN_ID, 'shop #' . self::UNKNOWN_ID];
        yield 'unknown shop in a list' => ['shopIds=' . self::DEFAULT_SHOP_ID . ',' . self::UNKNOWN_ID, 'shop #' . self::UNKNOWN_ID];
        yield 'unknown shop group' => ['shopGroupId=' . self::UNKNOWN_ID, 'shop_group #' . self::UNKNOWN_ID];
    }

    private function requestWithShopContext(string $shopContext): void
    {
        $this->getItem('/api-clients/infos?' . $shopContext, [], null, ['auth_bearer' => $this->getBearerToken()]);
    }

    /**
     * @param int[] $contextShopIds
     */
    private function assertLegacyShopContext(int $contextType, int $shopId, array $contextShopIds): void
    {
        $this->assertSame($contextType, Shop::getContext());
        $this->assertSame($shopId, (int) Context::getContext()->shop->id);
        $this->assertEqualsCanonicalizing($contextShopIds, array_values(Shop::getContextListShopID()));
    }

    public static function getProtectedEndpoints(): iterable
    {
        yield 'get endpoint' => [
            'GET',
            '/api-clients/infos?shopId=' . self::DEFAULT_SHOP_ID,
            'application/json',
            false,
        ];
    }
}

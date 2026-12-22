<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\ApiPlatform\EndPoint;

use Db;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Shop;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ShopResetter;
use Zone;

/**
 * The shop context of the request must also apply to the legacy code: ObjectModel::delete()
 * only removes an entity from the shops of the legacy context.
 */
final class LegacyShopContextEndpointTest extends ApiTestCase
{
    private const DEFAULT_SHOP_ID = 1;

    private static int $secondShopId;
    private static int $thirdShopId;
    private static int $secondGroupId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::updateConfiguration(MultistoreConfig::FEATURE_STATUS, 1);
        self::getContainer()->get(FeatureFlagManager::class)->enable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);

        self::$secondShopId = self::addShop('Legacy context shop 2', (int) Shop::getGroupFromShop(self::DEFAULT_SHOP_ID, true));
        self::$secondGroupId = self::addShopGroup('Legacy context group 2');
        self::$thirdShopId = self::addShop('Legacy context shop 3', self::$secondGroupId);
    }

    public static function tearDownAfterClass(): void
    {
        self::getContainer()->get(FeatureFlagManager::class)->disable(FeatureFlagSettings::FEATURE_FLAG_ADMIN_API_MULTISTORE);
        ShopResetter::resetShops();
        DatabaseDump::restoreTables(['zone', 'zone_shop']);
        parent::tearDownAfterClass();
    }

    public function getProtectedEndpoints(): iterable
    {
        yield 'delete zone' => ['DELETE', '/zones/1'];
    }

    public function testDeleteOnlyAppliesToTheRequestedShops(): void
    {
        $this->assertSame([self::$secondShopId, self::$thirdShopId], $this->deleteZone('shopId=' . self::DEFAULT_SHOP_ID));
        $this->assertSame([self::DEFAULT_SHOP_ID, self::$thirdShopId], $this->deleteZone('shopId=' . self::$secondShopId));
        $this->assertSame([self::DEFAULT_SHOP_ID, self::$secondShopId], $this->deleteZone('shopGroupId=' . self::$secondGroupId));
        $this->assertSame([], $this->deleteZone('allShops=1'));
    }

    public function testListOfShopsNeverAppliesOutsideOfTheList(): void
    {
        // The legacy context cannot target several shops: only the context shop, here the lowest id of the list, is used
        $this->assertSame(
            [self::DEFAULT_SHOP_ID, self::$thirdShopId],
            $this->deleteZone('shopIds=' . self::$secondShopId . ',' . self::$thirdShopId)
        );
    }

    /**
     * @return int[] Shops still associated with the zone
     */
    private function deleteZone(string $shopContext): array
    {
        $zone = new Zone();
        $zone->name = 'Legacy context zone';
        $zone->id_shop_list = [self::DEFAULT_SHOP_ID, self::$secondShopId, self::$thirdShopId];
        $zone->add();

        // A real request starts on the default shop
        Shop::setContext(Shop::CONTEXT_SHOP, self::DEFAULT_SHOP_ID);
        $this->deleteItem('/zones/' . $zone->id . '?' . $shopContext, ['zone_write']);

        return array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT id_shop FROM ' . _DB_PREFIX_ . 'zone_shop WHERE id_zone = ' . (int) $zone->id . ' ORDER BY id_shop',
            true,
            false
        ), 'id_shop'));
    }
}

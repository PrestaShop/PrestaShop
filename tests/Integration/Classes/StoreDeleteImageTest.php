<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Configuration as LegacyConfiguration;
use ImageType;
use Language;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShopBundle\Entity\Shop;
use PrestaShopBundle\Entity\ShopGroup;
use Shop as LegacyShop;
use Store;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class StoreDeleteImageTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['shop', 'shop_url', 'configuration', 'store', 'store_lang', 'store_shop'];

    private static int $secondShopId;

    /** @var string[] */
    private array $writtenFiles = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyConfiguration::resetStaticCache();
        LegacyShop::resetStaticCache();
        self::bootKernel();

        $entityManager = self::$kernel->getContainer()->get('doctrine.orm.entity_manager');
        $shop = new Shop();
        $shop->setActive(true);
        $shop->setIdCategory(2);
        $shop->setName('test_shop_store_image');
        $shop->setShopGroup($entityManager->find(ShopGroup::class, 1));
        $shop->setColor('green');
        $shop->setThemeName(Theme::getDefaultTheme());
        $shop->setDeleted(false);
        $entityManager->persist($shop);
        $entityManager->flush();
        self::$secondShopId = (int) $shop->getId();

        LegacyShop::resetStaticCache();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyShop::resetStaticCache();
        LegacyConfiguration::resetStaticCache();
    }

    protected function tearDown(): void
    {
        // A failed assertion must not leave files in img/st/ for the next tests.
        foreach ($this->writtenFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->writtenFiles = [];
        LegacyConfiguration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 0);
        LegacyShop::resetStaticCache();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);
        parent::tearDown();
    }

    public function testDeletingAStoreRemovesItsImages(): void
    {
        self::bootKernel();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);

        $store = $this->createStore();
        $files = $this->writeImages((int) $store->id);

        self::assertTrue($store->delete());
        self::assertFalse(Store::storeExists((int) $store->id));
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
    }

    public function testImagesAreKeptWhileAnotherShopStillHasTheStore(): void
    {
        self::bootKernel();
        LegacyConfiguration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 1);
        LegacyShop::resetStaticCache();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);

        $store = $this->createStore([1, self::$secondShopId]);
        $files = $this->writeImages((int) $store->id);

        // Taken out of shop 1 only: shop 2 still shows it, with its picture.
        $store->id_shop_list = [1];
        self::assertTrue($store->delete());
        foreach ($files as $file) {
            self::assertFileExists($file);
        }

        // Taken out of the last shop: the store is gone, and its picture with it.
        $store = new Store((int) $store->id);
        $store->id_shop_list = [self::$secondShopId];
        self::assertTrue($store->delete());
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
    }

    /**
     * @param int[] $shopIds the shops the store is added to, the context shop when empty
     */
    private function createStore(array $shopIds = []): Store
    {
        $store = new Store();
        if ($shopIds !== []) {
            $store->id_shop_list = $shopIds;
        }
        $store->id_country = (int) LegacyConfiguration::get('PS_COUNTRY_DEFAULT') ?: 1;
        $store->city = 'Image city';
        $store->active = true;
        $names = [];
        $addresses = [];
        foreach (Language::getIDs(false) as $langId) {
            $names[(int) $langId] = 'Store with an image';
            $addresses[(int) $langId] = 'Image street';
        }
        $store->name = $names;
        $store->address1 = $addresses;
        self::assertTrue($store->add());

        return $store;
    }

    /**
     * Writes the files an uploaded store picture leaves in img/st/: the
     * original and one thumbnail per image type of stores.
     *
     * @return string[]
     */
    private function writeImages(int $storeId): array
    {
        $files = [_PS_STORE_IMG_DIR_ . $storeId . '.jpg'];
        foreach (ImageType::getImagesTypes('stores') as $imageType) {
            $files[] = _PS_STORE_IMG_DIR_ . $storeId . '-' . stripslashes($imageType['name']) . '.jpg';
        }
        foreach ($files as $file) {
            file_put_contents($file, 'image');
            $this->writtenFiles[] = $file;
        }

        return $files;
    }
}

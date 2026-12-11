<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Db;
use Image;
use ImageType;
use Shop as LegacyShop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class ImageDuplicateProductImagesTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['shop', 'shop_group', 'product_shop', 'image', 'image_lang', 'image_shop'];
    private const SOURCE_PRODUCT_ID = 999501;
    private const TARGET_PRODUCT_ID = 999502;

    /** @var string[] */
    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyShop::resetStaticCache();
        LegacyShop::setContext(LegacyShop::CONTEXT_ALL);
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->createdFiles = [];

        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        LegacyShop::resetStaticCache();
        LegacyShop::setContext(LegacyShop::CONTEXT_ALL);
        parent::tearDown();
    }

    public function testDuplicateProductImagesCopiesShopsFromSourceImageAndAllSupportedFormats(): void
    {
        $db = Db::getInstance();
        $secondShopId = $this->createTestShop('test_dup_img_group', 'test_dup_img_shop');
        LegacyShop::resetStaticCache();

        $this->insertProductShops(self::SOURCE_PRODUCT_ID, [1, $secondShopId]);
        $this->insertProductShops(self::TARGET_PRODUCT_ID, [1, $secondShopId]);

        $imageOld = new Image();
        $imageOld->id_product = self::SOURCE_PRODUCT_ID;
        $imageOld->position = 1;
        $imageOld->cover = true;
        $imageOld->id_shop_list = [1, $secondShopId];
        $this->assertTrue((bool) $imageOld->add());

        $imageTypes = ImageType::getImagesTypes('products');
        $this->assertNotEmpty($imageTypes);
        $typeName = $imageTypes[0]['name'];

        $oldBasePath = $imageOld->getPathForCreation();
        $this->createDummyFile($oldBasePath . '.jpg');
        foreach (['jpg', 'webp', 'avif'] as $format) {
            $this->createDummyFile($oldBasePath . '-' . $typeName . '.' . $format);
        }

        $this->assertTrue((bool) Image::duplicateProductImages(self::SOURCE_PRODUCT_ID, self::TARGET_PRODUCT_ID, []));

        $newRows = $db->executeS(
            'SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image` WHERE `id_product` = ' . self::TARGET_PRODUCT_ID
        );
        $this->assertCount(1, $newRows);

        $imageNew = new Image((int) $newRows[0]['id_image']);
        $newBasePath = _PS_PRODUCT_IMG_DIR_ . $imageNew->getExistingImgPath();
        $this->createdFiles[] = $newBasePath . '.jpg';
        foreach (['jpg', 'webp', 'avif'] as $format) {
            $this->createdFiles[] = $newBasePath . '-' . $typeName . '.' . $format;
        }

        $this->assertFileExists($newBasePath . '.jpg');
        $this->assertFileExists($newBasePath . '-' . $typeName . '.jpg');
        $this->assertFileExists($newBasePath . '-' . $typeName . '.webp');
        $this->assertFileExists($newBasePath . '-' . $typeName . '.avif');

        $newShops = $imageNew->getAssociatedShops();
        sort($newShops);
        $expectedShops = [1, $secondShopId];
        sort($expectedShops);
        $this->assertSame($expectedShops, $newShops);
    }

    public function testDuplicateProductImagesIntersectsDifferentProductShopsWithoutLeakingContextShops(): void
    {
        $db = Db::getInstance();
        $secondShopId = $this->createTestShop('test_dup_img_group_2', 'test_dup_img_shop_2');
        $thirdShopId = $this->createTestShop('test_dup_img_group_3', 'test_dup_img_shop_3');
        LegacyShop::resetStaticCache();

        $secondTargetProductId = self::TARGET_PRODUCT_ID + 1;
        $this->insertProductShops(self::SOURCE_PRODUCT_ID, [1, $secondShopId]);
        $this->insertProductShops(self::TARGET_PRODUCT_ID, [$secondShopId, $thirdShopId]);
        $this->insertProductShops($secondTargetProductId, [$secondShopId, $thirdShopId]);

        $imageShared = new Image();
        $imageShared->id_product = self::SOURCE_PRODUCT_ID;
        $imageShared->position = 1;
        $imageShared->cover = true;
        $imageShared->id_shop_list = [1, $secondShopId];
        $this->assertTrue((bool) $imageShared->add());
        $this->createDummyFile($imageShared->getPathForCreation() . '.jpg');

        $imageOnlyShop1 = new Image();
        $imageOnlyShop1->id_product = self::SOURCE_PRODUCT_ID;
        $imageOnlyShop1->position = 2;
        $imageOnlyShop1->cover = null;
        $imageOnlyShop1->id_shop_list = [1];
        $this->assertTrue((bool) $imageOnlyShop1->add());
        $this->createDummyFile($imageOnlyShop1->getPathForCreation() . '.jpg');

        // Case 1: CONTEXT_ALL (shops 1, $secondShopId, $thirdShopId are all in context).
        // Must associate only [$secondShopId], skipping $imageOnlyShop1 (empty intersection).
        LegacyShop::setContext(LegacyShop::CONTEXT_ALL);
        $this->assertTrue((bool) Image::duplicateProductImages(self::SOURCE_PRODUCT_ID, self::TARGET_PRODUCT_ID, []));

        $newRows = $db->executeS(
            'SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image` WHERE `id_product` = ' . self::TARGET_PRODUCT_ID
        );
        $this->assertCount(1, $newRows);
        $imageNew = new Image((int) $newRows[0]['id_image']);
        $this->createdFiles[] = _PS_PRODUCT_IMG_DIR_ . $imageNew->getExistingImgPath() . '.jpg';
        $this->assertSame([$secondShopId], $imageNew->getAssociatedShops());

        // Case 2: single-shop context set to Shop 1 (outside the intersection [$secondShopId]).
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);
        $this->assertTrue((bool) Image::duplicateProductImages(self::SOURCE_PRODUCT_ID, $secondTargetProductId, []));

        $newRows2 = $db->executeS(
            'SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image` WHERE `id_product` = ' . $secondTargetProductId
        );
        $this->assertCount(1, $newRows2);
        $imageNew2 = new Image((int) $newRows2[0]['id_image']);
        $this->createdFiles[] = _PS_PRODUCT_IMG_DIR_ . $imageNew2->getExistingImgPath() . '.jpg';
        $this->assertSame([$secondShopId], $imageNew2->getAssociatedShops());
    }

    private function createTestShop(string $groupName, string $shopName): int
    {
        $db = Db::getInstance();
        $db->insert('shop_group', [
            'name' => $groupName,
            'color' => '',
            'share_customer' => 0,
            'share_order' => 0,
            'share_stock' => 0,
            'active' => 1,
            'deleted' => 0,
        ]);
        $groupId = (int) $db->Insert_ID();
        $db->insert('shop', [
            'id_shop_group' => $groupId,
            'name' => $shopName,
            'color' => '',
            'id_category' => 2,
            'theme_name' => 'classic',
            'active' => 1,
            'deleted' => 0,
        ]);

        return (int) $db->Insert_ID();
    }

    /**
     * @param int[] $shopIds
     */
    private function insertProductShops(int $productId, array $shopIds): void
    {
        $db = Db::getInstance();
        $now = date('Y-m-d H:i:s');
        foreach ($shopIds as $shopId) {
            $db->insert('product_shop', [
                'id_product' => $productId,
                'id_shop' => $shopId,
                'id_category_default' => 2,
                'id_tax_rules_group' => 0,
                'date_add' => $now,
                'date_upd' => $now,
            ]);
        }
    }

    private function createDummyFile(string $path): void
    {
        file_put_contents($path, 'dummy');
        $this->createdFiles[] = $path;
    }
}

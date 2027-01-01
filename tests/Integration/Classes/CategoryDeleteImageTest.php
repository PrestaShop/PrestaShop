<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Cache;
use Category;
use Configuration as LegacyConfiguration;
use ImageType;
use Language;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShop\PrestaShop\Core\Image\ImageFormatConfiguration;
use PrestaShopBundle\Entity\Shop;
use PrestaShopBundle\Entity\ShopGroup;
use Shop as LegacyShop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class CategoryDeleteImageTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = [
        'shop',
        'shop_url',
        'configuration',
        'category',
        'category_lang',
        'category_shop',
        'category_group',
    ];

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
        $shop->setName('test_shop_category_image');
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

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);
    }

    protected function tearDown(): void
    {
        // A failed assertion must not leave files in img/ for the next tests.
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

    public function testDeletingACategoryRemovesTheImagesOfItAndItsChildren(): void
    {
        $parent = $this->createCategory((int) LegacyConfiguration::get('PS_HOME_CATEGORY'));
        $child = $this->createCategory((int) $parent->id);
        $files = array_merge(
            $this->writeFiles($this->coverFiles((int) $parent->id)),
            $this->writeFiles($this->thumbnailFiles((int) $parent->id)),
            $this->writeFiles($this->coverFiles((int) $child->id)),
            $this->writeFiles($this->thumbnailFiles((int) $child->id))
        );
        // Ids which only share digits with the deleted one.
        $neighbourFiles = [];
        foreach ([$parent->id . '0', $parent->id . '99', '9' . $parent->id] as $neighbourId) {
            $neighbourFiles = array_merge(
                $neighbourFiles,
                $this->writeFiles($this->coverFiles((int) $neighbourId)),
                $this->writeFiles($this->thumbnailFiles((int) $neighbourId))
            );
        }

        // The parent was cached, without its child in the tree, while the child was created.
        Cache::clean('objectmodel_Category_*');
        self::assertTrue((new Category((int) $parent->id))->delete());
        self::assertFalse(Category::categoryExists((int) $child->id));

        self::assertSame([], array_values(array_filter($files, 'file_exists')));
        self::assertSame($neighbourFiles, array_values(array_filter($neighbourFiles, 'file_exists')));
    }

    public function testImagesAreKeptWhileAnotherShopStillHasTheCategory(): void
    {
        LegacyConfiguration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 1);
        LegacyShop::resetStaticCache();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);

        $category = $this->createCategory((int) LegacyConfiguration::get('PS_HOME_CATEGORY'), [1, self::$secondShopId]);
        $files = array_merge(
            $this->writeFiles($this->coverFiles((int) $category->id)),
            $this->writeFiles($this->thumbnailFiles((int) $category->id))
        );

        // Taken out of shop 1 only: shop 2 still shows it, with its pictures.
        $category->id_shop_list = [1];
        self::assertTrue($category->delete());
        self::assertSame($files, array_values(array_filter($files, 'file_exists')));

        // Taken out of the last shop: the category is gone, and its pictures with it.
        $category = new Category((int) $category->id);
        $category->id_shop_list = [self::$secondShopId];
        self::assertTrue($category->delete());
        self::assertSame([], array_values(array_filter($files, 'file_exists')));
    }

    public function testDeletingTheCoverKeepsTheThumbnail(): void
    {
        $category = $this->createCategory((int) LegacyConfiguration::get('PS_HOME_CATEGORY'));
        $thumbnailFiles = $this->writeFiles($this->thumbnailFiles((int) $category->id));

        // The two ways the cover is removed: on upload of a new one and on deletion.
        foreach ([false, true] as $forceDelete) {
            $coverFiles = $this->writeFiles($this->coverFiles((int) $category->id));

            self::assertTrue($category->deleteImage($forceDelete));

            self::assertSame([], array_values(array_filter($coverFiles, 'file_exists')));
            self::assertSame($thumbnailFiles, array_values(array_filter($thumbnailFiles, 'file_exists')));
        }
    }

    /**
     * @param int[] $shopIds the shops the category is added to, the context shop when empty
     */
    private function createCategory(int $parentId, array $shopIds = []): Category
    {
        $category = new Category();
        if ($shopIds !== []) {
            $category->id_shop_list = $shopIds;
        }
        $category->id_parent = $parentId;
        $names = [];
        $linkRewrites = [];
        foreach (Language::getIDs(false) as $langId) {
            $names[(int) $langId] = 'Category with images';
            $linkRewrites[(int) $langId] = 'category-with-images';
        }
        $category->name = $names;
        $category->link_rewrite = $linkRewrites;
        self::assertTrue($category->add());

        return $category;
    }

    /**
     * The files of a cover in img/c/ and its back office previews in img/tmp/.
     *
     * @return string[]
     */
    private function coverFiles(int $categoryId): array
    {
        return array_merge(
            [
                _PS_CAT_IMG_DIR_ . $categoryId . '.jpg',
                _PS_TMP_IMG_DIR_ . 'category_' . $categoryId . '.jpg',
            ],
            $this->resizedFiles((string) $categoryId)
        );
    }

    /**
     * The files of a thumbnail in img/c/ and its back office preview in img/tmp/.
     *
     * @return string[]
     */
    private function thumbnailFiles(int $categoryId): array
    {
        return array_merge(
            [
                _PS_CAT_IMG_DIR_ . $categoryId . '_thumb.jpg',
                _PS_TMP_IMG_DIR_ . 'category_' . $categoryId . '_thumb.jpg',
            ],
            $this->resizedFiles($categoryId . '_thumb')
        );
    }

    /**
     * @return string[]
     */
    private function resizedFiles(string $name): array
    {
        $files = [];
        foreach (ImageType::getImagesTypes('categories') as $imageType) {
            foreach (ImageFormatConfiguration::SUPPORTED_FORMATS as $imageFormat) {
                $files[] = _PS_CAT_IMG_DIR_ . $name . '-' . stripslashes($imageType['name']) . '.' . $imageFormat;
                $files[] = _PS_CAT_IMG_DIR_ . $name . '-' . stripslashes($imageType['name']) . '2x.' . $imageFormat;
            }
        }

        return $files;
    }

    /**
     * @param string[] $files
     *
     * @return string[]
     */
    private function writeFiles(array $files): array
    {
        foreach ($files as $file) {
            file_put_contents($file, 'image');
            $this->writtenFiles[] = $file;
        }

        return $files;
    }
}

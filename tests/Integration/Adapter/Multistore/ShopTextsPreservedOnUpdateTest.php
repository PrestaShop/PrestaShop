<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Multistore;

use Configuration;
use Db;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\LanguageContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\BulkToggleCarrierStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\EditCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\BulkUpdateCategoriesStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Category\Command\EditRootCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\BulkDisableCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\BulkEnableCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\EditCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\BulkDisableCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\BulkEnableCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\EditCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\Meta\Command\EditMetaCommand;
use PrestaShopBundle\Entity\Shop;
use PrestaShopBundle\Entity\ShopGroup;
use Shop as LegacyShop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

/**
 * Changing one field for all shops must not replace the other texts of each shop with those of the default shop.
 */
class ShopTextsPreservedOnUpdateTest extends KernelTestCase
{
    private const LANG_ID = 1;

    private const TABLES_TO_RESTORE = [
        'carrier', 'carrier_group', 'carrier_lang', 'carrier_shop', 'carrier_tax_rules_group_shop', 'carrier_zone',
        'category', 'category_group', 'category_lang', 'category_shop',
        'cms', 'cms_lang', 'cms_shop',
        'cms_category', 'cms_category_lang', 'cms_category_shop',
        'configuration', 'delivery', 'meta', 'meta_lang', 'order_carrier', 'range_price', 'range_weight', 'shop', 'shop_url',
    ];

    private static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::restore();
        self::bootKernel();

        $container = self::$kernel->getContainer();
        $container->get('prestashop.adapter.legacy.configuration')->set('PS_MULTISHOP_FEATURE_ACTIVE', 1);

        $entityManager = $container->get('doctrine.orm.entity_manager');
        $shop = new Shop();
        $shop->setActive(true);
        $shop->setIdCategory(2);
        $shop->setName('test_shop_texts');
        $shop->setShopGroup($entityManager->find(ShopGroup::class, 1));
        $shop->setColor('red');
        $shop->setThemeName(Theme::getDefaultTheme());
        $shop->setDeleted(false);
        $entityManager->persist($shop);
        $entityManager->flush();
        self::$secondShopId = (int) $shop->getId();
        LegacyShop::resetStaticCache();
    }

    public static function tearDownAfterClass(): void
    {
        self::restore();
        LegacyShop::setContext(LegacyShop::CONTEXT_SHOP, 1);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        /** @var LanguageContextBuilder $languageContextBuilder */
        $languageContextBuilder = self::getContainer()->get('test_language_context_builder');
        $languageContextBuilder->setLanguageId(self::LANG_ID);
        $languageContextBuilder->setDefaultLanguageId(self::LANG_ID);
        LegacyShop::setContext(LegacyShop::CONTEXT_ALL);
    }

    /**
     * @dataProvider provideCommands
     *
     * @param array<string, string> $expectedChanges the fields the command changes in every shop
     */
    public function testTheOtherTextsOfEachShopAreKept(string $table, int $id, callable $createCommand, array $expectedChanges): void
    {
        $this->associateWithSecondShop($table, $id);
        $expected = [];
        foreach ([1, self::$secondShopId] as $shopId) {
            $expected[$shopId] = array_merge($this->giveOwnTexts($table, $id, $shopId), $expectedChanges);
        }

        $this->getCommandBus()->handle($createCommand($id));

        foreach ($expected as $shopId => $texts) {
            self::assertSame($texts, $this->getTexts($table, $id, $shopId), 'Unexpected texts in shop ' . $shopId);
        }
    }

    public static function provideCommands(): iterable
    {
        yield 'bulk status of categories' => ['category', 4, fn (int $id) => new BulkUpdateCategoriesStatusCommand([$id], false), []];
        yield 'name of a category' => [
            'category', 4,
            fn (int $id) => (new EditCategoryCommand($id))->setLocalizedNames([self::LANG_ID => 'New']),
            ['name' => 'New'],
        ];
        yield 'name of a home category' => [
            'category', 2,
            fn (int $id) => (new EditRootCategoryCommand($id))->setLocalizedNames([self::LANG_ID => 'New']),
            ['name' => 'New'],
        ];
        yield 'bulk disable of CMS pages' => ['cms', 1, fn (int $id) => new BulkDisableCmsPageCommand([$id]), []];
        yield 'bulk enable of CMS pages' => ['cms', 1, fn (int $id) => new BulkEnableCmsPageCommand([$id]), []];
        yield 'title of a CMS page' => [
            'cms', 1,
            fn (int $id) => (new EditCmsPageCommand($id))->setLocalizedTitle([self::LANG_ID => 'New']),
            ['meta_title' => 'New'],
        ];
        yield 'bulk disable of CMS categories' => ['cms_category', 1, fn (int $id) => new BulkDisableCmsPageCategoryCommand([$id]), []];
        yield 'bulk enable of CMS categories' => ['cms_category', 1, fn (int $id) => new BulkEnableCmsPageCategoryCommand([$id]), []];
        yield 'name of a CMS category' => [
            'cms_category', 1,
            fn (int $id) => (new EditCmsPageCategoryCommand($id))->setLocalisedName([self::LANG_ID => 'New']),
            ['name' => 'New'],
        ];
        yield 'title of a SEO page' => [
            'meta', 1,
            fn (int $id) => (new EditMetaCommand($id))->setLocalisedPageTitles([self::LANG_ID => 'New']),
            ['title' => 'New'],
        ];
        yield 'bulk status of carriers' => ['carrier', 2, fn (int $id) => new BulkToggleCarrierStatusCommand([$id], false), []];
        yield 'name of a carrier' => ['carrier', 3, fn (int $id) => (new EditCarrierCommand($id))->setName('New'), []];
    }

    /**
     * A shop that has no text yet gets all of them, not only the ones that change.
     */
    public function testAShopWithoutTextGetsAllOfThem(): void
    {
        $texts = $this->giveOwnTexts('category', 5, 1);
        Db::getInstance()->delete('category_lang', 'id_category = 5 AND id_shop = ' . self::$secondShopId);

        $this->getCommandBus()->handle(new BulkUpdateCategoriesStatusCommand([5], false));

        self::assertSame($texts, $this->getTexts('category', 5, self::$secondShopId));
    }

    /**
     * Editing a carrier used by an order creates a new version of it, which keeps the texts of each shop too.
     */
    public function testTheNewVersionOfACarrierKeepsTheTextsOfEachShop(): void
    {
        $this->associateWithSecondShop('carrier', 1);
        $expected = [];
        foreach ([1, self::$secondShopId] as $shopId) {
            $expected[$shopId] = $this->giveOwnTexts('carrier', 1, $shopId);
        }
        Db::getInstance()->insert('order_carrier', ['id_order' => 1, 'id_carrier' => 1, 'date_add' => date('Y-m-d H:i:s')]);

        $newCarrierId = $this->getCommandBus()->handle((new EditCarrierCommand(1))->setName('New'))->getValue();

        self::assertNotSame(1, $newCarrierId);
        foreach ($expected as $shopId => $texts) {
            self::assertSame($texts, $this->getTexts('carrier', $newCarrierId, $shopId), 'Unexpected texts in shop ' . $shopId);
        }
    }

    private function associateWithSecondShop(string $table, int $id): void
    {
        if (!LegacyShop::isTableAssociated($table)) {
            return;
        }
        Db::getInstance()->insert($table . '_shop', ['id_' . $table => $id, 'id_shop' => self::$secondShopId], false, true, Db::INSERT_IGNORE);
    }

    /**
     * @return array<string, string>
     */
    private function giveOwnTexts(string $table, int $id, int $shopId): array
    {
        $rows = Db::getInstance()->executeS(sprintf('SELECT * FROM `%s%s_lang` WHERE `id_%s` = %d AND id_shop = 1', _DB_PREFIX_, $table, $table, $id));
        self::assertNotEmpty($rows);
        foreach ($rows as $row) {
            foreach (array_keys($row) as $column) {
                if (!str_starts_with($column, 'id_')) {
                    $row[$column] = $column . '-shop-' . $shopId;
                }
            }
            $row['id_shop'] = $shopId;
            Db::getInstance()->insert($table . '_lang', $row, false, true, Db::REPLACE);
        }

        return $this->getTexts($table, $id, $shopId);
    }

    /**
     * @return array<string, string>
     */
    private function getTexts(string $table, int $id, int $shopId): array
    {
        $row = Db::getInstance()->getRow(
            sprintf('SELECT * FROM `%s%s_lang` WHERE `id_%s` = %d AND id_lang = %d AND id_shop = %d', _DB_PREFIX_, $table, $table, $id, self::LANG_ID, $shopId),
            false
        );
        self::assertIsArray($row, 'No text in shop ' . $shopId);

        return array_filter($row, fn (string $column) => !str_starts_with($column, 'id_'), ARRAY_FILTER_USE_KEY);
    }

    private function getCommandBus(): CommandBusInterface
    {
        return self::getContainer()->get('prestashop.core.command_bus');
    }

    private static function restore(): void
    {
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Configuration::resetStaticCache();
        LegacyShop::resetStaticCache();
    }
}

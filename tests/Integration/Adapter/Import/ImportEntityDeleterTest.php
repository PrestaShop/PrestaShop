<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Import;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\Import\ImportEntityDeleter;
use PrestaShop\PrestaShop\Core\Image\Deleter\ImageFileDeleterInterface;
use PrestaShop\PrestaShop\Core\Import\Entity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class ImportEntityDeleterTest extends KernelTestCase
{
    private const CATEGORY_TABLES = ['category', 'category_lang', 'category_shop'];

    private Connection $connection;
    private string $dbPrefix;
    private Configuration $configuration;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->configuration = self::getContainer()->get('prestashop.adapter.legacy.configuration');
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(self::CATEGORY_TABLES);
        parent::tearDown();
    }

    public function testDeletingAllCategoriesKeepsOnlyTheRootAndHomeCategories(): void
    {
        $protectedCategoryIds = [
            $this->configuration->getInt('PS_ROOT_CATEGORY'),
            $this->configuration->getInt('PS_HOME_CATEGORY'),
        ];
        sort($protectedCategoryIds);

        foreach (self::CATEGORY_TABLES as $table) {
            $this->assertGreaterThan(2, count($this->getCategoryIds($table)));
        }

        // The image deleter is replaced so that the category images of the test shop stay on disk.
        $deleter = new ImportEntityDeleter(
            $this->connection,
            $this->dbPrefix,
            $this->configuration,
            $this->createMock(ImageFileDeleterInterface::class)
        );
        $deleter->deleteAll(Entity::TYPE_CATEGORIES);

        foreach (self::CATEGORY_TABLES as $table) {
            $this->assertSame($protectedCategoryIds, $this->getCategoryIds($table), $table);
        }
    }

    /**
     * @return int[]
     */
    private function getCategoryIds(string $table): array
    {
        $categoryIds = $this->connection->createQueryBuilder()
            ->select('DISTINCT c.id_category')
            ->from($this->dbPrefix . $table, 'c')
            ->orderBy('c.id_category', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn()
        ;

        return array_map('intval', $categoryIds);
    }
}

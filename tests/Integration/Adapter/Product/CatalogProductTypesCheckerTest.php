<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Product;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Product\CatalogProductTypesChecker;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CatalogProductTypesCheckerTest extends KernelTestCase
{
    private Connection $connection;

    private string $dbPrefix;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function testCatalogWithSeveralProductTypes(): void
    {
        $this->setAllProductTypes(ProductType::TYPE_STANDARD);
        $this->setProductType($this->getFirstProductId(), ProductType::TYPE_VIRTUAL);

        $this->assertTrue($this->createChecker()->hasSeveralProductTypes());
    }

    public function testCatalogWithASingleProductType(): void
    {
        $this->setAllProductTypes(ProductType::TYPE_COMBINATIONS);

        $this->assertFalse($this->createChecker()->hasSeveralProductTypes());
    }

    public function testProductsWithoutTypeAreIgnored(): void
    {
        $this->setAllProductTypes(ProductType::TYPE_STANDARD);
        $this->setProductType($this->getFirstProductId(), ProductType::TYPE_UNDEFINED);

        $this->assertFalse($this->createChecker()->hasSeveralProductTypes());
    }

    public function testEmptyCatalog(): void
    {
        $this->setAllProductTypes(ProductType::TYPE_UNDEFINED);

        $this->assertFalse($this->createChecker()->hasSeveralProductTypes());
    }

    private function createChecker(): CatalogProductTypesChecker
    {
        return new CatalogProductTypesChecker($this->connection, $this->dbPrefix);
    }

    private function setAllProductTypes(string $productType): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . $this->dbPrefix . 'product SET product_type = :productType',
            ['productType' => $productType]
        );
    }

    private function setProductType(int $productId, string $productType): void
    {
        $this->connection->update($this->dbPrefix . 'product', ['product_type' => $productType], ['id_product' => $productId]);
    }

    private function getFirstProductId(): int
    {
        return (int) $this->connection->createQueryBuilder()
            ->select('p.id_product')
            ->from($this->dbPrefix . 'product', 'p')
            ->orderBy('p.id_product', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne()
        ;
    }
}

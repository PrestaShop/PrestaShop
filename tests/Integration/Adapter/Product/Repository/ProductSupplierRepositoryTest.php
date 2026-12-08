<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Product\Repository;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use PrestaShop\PrestaShop\Adapter\Product\AbstractProductSupplierHandler;
use PrestaShop\PrestaShop\Adapter\Product\QueryHandler\GetProductSupplierOptionsHandler;
use PrestaShop\PrestaShop\Adapter\Product\Repository\ProductRepository;
use PrestaShop\PrestaShop\Adapter\Product\Repository\ProductSupplierRepository;
use PrestaShop\PrestaShop\Adapter\Product\Validate\ProductSupplierValidator;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\Supplier\Query\GetProductSupplierOptions;
use PrestaShop\PrestaShop\Core\Domain\Product\Supplier\QueryResult\ProductSupplierForEditing;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\Supplier\ValueObject\SupplierId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProductSupplierRepositoryTest extends KernelTestCase
{
    private const PREFIX = 'orphan_supplier_fixture_';

    private Connection $connection;
    private ProductSupplierRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        // A separate session and prefix isolate temporary fixtures from the shop tables.
        $configuration = new Configuration();
        $configuration->setSchemaManagerFactory(new DefaultSchemaManagerFactory());
        $this->connection = DriverManager::getConnection($connection->getParams(), $configuration);
        $this->connection->executeStatement('CREATE TEMPORARY TABLE ' . self::PREFIX . 'product (id_product INT PRIMARY KEY, id_supplier INT NOT NULL)');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE ' . self::PREFIX . 'supplier (id_supplier INT PRIMARY KEY, name VARCHAR(64) NOT NULL, active TINYINT NOT NULL)');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE ' . self::PREFIX . 'product_supplier (id_product_supplier INT PRIMARY KEY, id_product INT NOT NULL, id_product_attribute INT NOT NULL, id_supplier INT NOT NULL, product_supplier_reference VARCHAR(64) NOT NULL, product_supplier_price_te DECIMAL(20, 6) NOT NULL, id_currency INT NOT NULL)');
        foreach ([1001 => 201, 1002 => 299, 1003 => 0] as $productId => $supplierId) {
            $this->connection->insert(self::PREFIX . 'product', ['id_product' => $productId, 'id_supplier' => $supplierId]);
        }
        $this->connection->insert(self::PREFIX . 'supplier', ['id_supplier' => 201, 'name' => 'Fixture supplier A', 'active' => 1]);
        $this->connection->insert(self::PREFIX . 'supplier', ['id_supplier' => 202, 'name' => 'Fixture supplier B', 'active' => 0]);
        $this->association(301, 1001, 0, 201, 'FIXTURE-A', '12.340000', 1);
        $this->association(302, 1001, 0, 299, '', '0.000000', 0);
        $this->association(303, 1002, 0, 299, '', '0.000000', 0);
        $this->repository = new ProductSupplierRepository($this->connection, self::PREFIX, $this->createMock(ProductSupplierValidator::class));
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
        parent::tearDown();
    }

    public function testMissingSupplierIsNotOfferedForEditing(): void
    {
        $items = $this->editing(1001);
        self::assertCount(1, $items);
        self::assertSame(301, $items[0]->getProductSupplierId());
        self::assertSame(1001, $items[0]->getProductId());
        self::assertSame(201, $items[0]->getSupplierId());
        self::assertSame('Fixture supplier A', $items[0]->getSupplierName());
        self::assertSame('FIXTURE-A', $items[0]->getReference());
        self::assertSame('12.340000', $items[0]->getPriceTaxExcluded());
        self::assertSame(1, $items[0]->getCurrencyId());
        self::assertSame(0, $items[0]->getCombinationId());
    }

    public function testAssociatedIdsExcludeMissingSupplierAndRetainInactiveSupplier(): void
    {
        $this->association(304, 1001, 0, 202, 'INACTIVE', '7.000000', 2);
        $ids = array_map(static fn (SupplierId $id): int => $id->getValue(), $this->repository->getAssociatedSupplierIds(new ProductId(1001)));
        sort($ids);
        self::assertSame([201, 202], $ids);
    }

    public function testMissingDefaultSupplierIsNotReturned(): void
    {
        self::assertNull($this->repository->getDefaultSupplierId(new ProductId(1002)));
        self::assertSame(201, $this->repository->getDefaultSupplierId(new ProductId(1001))->getValue());
    }

    public function testEmptyAndUnknownProductHaveNoSuppliers(): void
    {
        foreach ([1003, 1999] as $productId) {
            self::assertSame([], $this->editing($productId));
            self::assertSame([], $this->repository->getAssociatedSupplierIds(new ProductId($productId)));
            self::assertNull($this->repository->getDefaultSupplierId(new ProductId($productId)));
        }
    }

    public function testDefaultSupplierRequiresAnAssociation(): void
    {
        $this->connection->update(self::PREFIX . 'product', ['id_supplier' => 202], ['id_product' => 1001]);
        self::assertNull($this->repository->getDefaultSupplierId(new ProductId(1001)));
    }

    public function testCombinationAndProductFiltersArePreserved(): void
    {
        $this->association(305, 1001, 7, 201, 'COMB-7', '8.000000', 1);
        $this->association(306, 1001, 7, 299, '', '0.000000', 0);
        $this->association(307, 1001, 8, 202, 'COMB-8', '9.000000', 2);
        $this->association(308, 1002, 7, 201, 'OTHER', '10.000000', 1);
        $items = $this->editing(1001, new CombinationId(7));
        self::assertCount(1, $items);
        self::assertSame(305, $items[0]->getProductSupplierId());
        self::assertSame(7, $items[0]->getCombinationId());
        self::assertSame('COMB-7', $items[0]->getReference());
        self::assertSame('8.000000', $items[0]->getPriceTaxExcluded());
    }

    public function testDuplicateSupplierNamesKeepTheirRealIds(): void
    {
        $this->connection->update(self::PREFIX . 'supplier', ['name' => 'Fixture supplier A'], ['id_supplier' => 202]);
        $this->association(309, 1001, 0, 202, 'DUPLICATE', '2.500000', 1);
        $items = $this->editing(1001);
        self::assertCount(2, $items);
        self::assertSame(['201 - Fixture supplier A', '202 - Fixture supplier A'], array_map(static fn (ProductSupplierForEditing $item): string => $item->getSupplierName(), $items));
    }

    public function testReadingDoesNotModifyStoredFixtures(): void
    {
        $before = $this->snapshot();
        $this->editing(1002);
        $this->repository->getAssociatedSupplierIds(new ProductId(1002));
        $this->repository->getDefaultSupplierId(new ProductId(1002));
        self::assertSame($before, $this->snapshot());
    }

    public function testQueryHandlerReturnsCoherentStandardAndCombinationOptions(): void
    {
        foreach ([ProductType::TYPE_STANDARD, ProductType::TYPE_COMBINATIONS] as $type) {
            $products = $this->createMock(ProductRepository::class);
            $products->method('getProductType')->willReturn(new ProductType($type));
            $options = (new GetProductSupplierOptionsHandler($this->repository, $products))->handle(new GetProductSupplierOptions(1001));
            self::assertSame(201, $options->getDefaultSupplierId());
            self::assertSame([201], $options->getSupplierIds());
            self::assertCount($type === ProductType::TYPE_STANDARD ? 1 : 0, $options->getProductSuppliers());
        }
    }

    public function testOnlyOrphanAssociationsHaveEmptyOptions(): void
    {
        $products = $this->createMock(ProductRepository::class);
        $products->method('getProductType')->willReturn(new ProductType(ProductType::TYPE_STANDARD));
        $options = (new GetProductSupplierOptionsHandler($this->repository, $products))->handle(new GetProductSupplierOptions(1002));
        self::assertSame(0, $options->getDefaultSupplierId());
        self::assertSame([], $options->getSupplierIds());
        self::assertSame([], $options->getProductSuppliers());
    }

    public function testExistingSupplierWithZeroValuesIsNotAnOrphan(): void
    {
        $this->association(310, 1003, 0, 202, '', '0.000000', 0);
        $items = $this->editing(1003);
        self::assertCount(1, $items);
        self::assertSame(202, $items[0]->getSupplierId());
        self::assertSame('', $items[0]->getReference());
        self::assertSame('0.000000', $items[0]->getPriceTaxExcluded());
        self::assertSame(0, $items[0]->getCurrencyId());
    }

    public function testMissingDefaultIsNotAutomaticallyReplaced(): void
    {
        $this->association(311, 1002, 0, 201, 'ALTERNATIVE', '3.000000', 1);
        self::assertNull($this->repository->getDefaultSupplierId(new ProductId(1002)));
        self::assertSame([201], array_map(static fn (SupplierId $id): int => $id->getValue(), $this->repository->getAssociatedSupplierIds(new ProductId(1002))));
        self::assertSame(299, (int) $this->connection->fetchOne('SELECT id_supplier FROM ' . self::PREFIX . 'product WHERE id_product = 1002'));
    }

    private function association(int $id, int $product, int $combination, int $supplier, string $reference, string $price, int $currency): void
    {
        $this->connection->insert(self::PREFIX . 'product_supplier', [
            'id_product_supplier' => $id,
            'id_product' => $product,
            'id_product_attribute' => $combination,
            'id_supplier' => $supplier,
            'product_supplier_reference' => $reference,
            'product_supplier_price_te' => $price,
            'id_currency' => $currency,
        ]);
    }

    /**
     * @return ProductSupplierForEditing[]
     */
    private function editing(int $productId, ?CombinationId $combination = null): array
    {
        $handler = new class($this->repository) extends AbstractProductSupplierHandler {
            public function read(ProductId $product, ?CombinationId $combination): array
            {
                return $this->getProductSuppliersInfo($product, $combination);
            }
        };

        return $handler->read(new ProductId($productId), $combination);
    }

    private function snapshot(): array
    {
        $rows = [];
        foreach (['product', 'supplier', 'product_supplier'] as $table) {
            $rows[$table] = $this->connection->fetchAllAssociative('SELECT * FROM ' . self::PREFIX . $table . ' ORDER BY 1');
        }

        return $rows;
    }
}

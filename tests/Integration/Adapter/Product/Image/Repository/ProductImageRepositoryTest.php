<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Product\Image\Repository;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Product\Image\Repository\ProductImageRepository;
use PrestaShop\PrestaShop\Adapter\Product\Image\Validate\ProductImageValidator;
use PrestaShop\PrestaShop\Adapter\Product\Repository\ProductRepository;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\QueryResult\ProductImageForThumbnailGeneration;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ProductImageRepositoryTest extends KernelTestCase
{
    public function testThumbnailPaginationKeepsItsInitialUpperBoundAndAcceptsGaps(): void
    {
        self::bootKernel();
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $prefix = 'thumbnail_test_' . bin2hex(random_bytes(6)) . '_';
        $table = $prefix . 'image';
        $connection->executeStatement('CREATE TEMPORARY TABLE ' . $table . ' (id_image INT PRIMARY KEY, id_product INT NOT NULL)');
        try {
            foreach ([2, 7] as $id) {
                $connection->insert($table, ['id_image' => $id, 'id_product' => 1]);
            }
            $repository = new ProductImageRepository(
                $connection,
                $prefix,
                $this->createMock(ProductRepository::class),
                $this->createMock(ProductImageValidator::class),
            );
            $bounds = $repository->getThumbnailGenerationBounds();
            self::assertSame(['maximumId' => 7, 'count' => 2], $bounds);
            $connection->insert($table, ['id_image' => 9, 'id_product' => 1]);

            $first = $repository->getImagesForThumbnailGeneration(0, $bounds['maximumId'], 1);
            $second = $repository->getImagesForThumbnailGeneration($first[0]->getImageId()->getValue(), $bounds['maximumId'], 1);

            self::assertSame(2, $first[0]->getImageId()->getValue());
            self::assertSame(7, $second[0]->getImageId()->getValue());
            self::assertSame([], $repository->getImagesForThumbnailGeneration(7, $bounds['maximumId'], 1));
            // Removing a row must not shift the following page as an offset would.
            $connection->delete($table, ['id_image' => 2]);
            self::assertSame([7], array_map(
                static fn (ProductImageForThumbnailGeneration $image): int => $image->getImageId()->getValue(),
                $repository->getImagesForThumbnailGeneration(2, $bounds['maximumId'], 100),
            ));
        } finally {
            $connection->executeStatement('DROP TEMPORARY TABLE ' . $table);
        }
    }
}

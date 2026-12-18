<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Service\Database;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use PDO;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Exception\DatabaseException;
use PrestaShopBundle\Service\Database\TransactionManager;

class TransactionManagerTest extends TestCase
{
    public function testItRefusesToRunWhenTheConnectionIsNotSharedWithTheLegacyDb(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getNativeConnection')->willReturn($this->createMock(PDO::class));
        $connection->expects($this->never())->method('beginTransaction');
        $entityManager = $this->createMock(EntityManager::class);
        $entityManager->method('getConnection')->willReturn($connection);

        $this->expectException(DatabaseException::class);

        (new TransactionManager($entityManager))->executeInTransaction(function (): void {
            $this->fail('The callable must not run outside a shared transaction.');
        });
    }
}

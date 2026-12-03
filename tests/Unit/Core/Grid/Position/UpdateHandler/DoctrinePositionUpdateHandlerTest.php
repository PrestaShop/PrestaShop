<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Position\UpdateHandler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Query\QueryBuilder;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Position\Exception\PositionUpdateException;
use PrestaShop\PrestaShop\Core\Grid\Position\PositionDefinitionInterface;
use PrestaShop\PrestaShop\Core\Grid\Position\UpdateHandler\DoctrinePositionUpdateHandler;

class DoctrinePositionUpdateHandlerTest extends TestCase
{
    public function testAFailedUpdateRollsTheTransactionBack(): void
    {
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('update')->willReturnSelf();
        $queryBuilder->method('set')->willReturnSelf();
        $queryBuilder->method('andWhere')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('executeStatement')->willThrowException(new DBALException('Update failed'));

        $connection = $this->createMock(Connection::class);
        $connection->method('createQueryBuilder')->willReturn($queryBuilder);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->never())->method('commit');
        $connection->expects($this->once())->method('rollBack');

        $definition = $this->createMock(PositionDefinitionInterface::class);
        $definition->method('getTable')->willReturn('category');
        $definition->method('getIdField')->willReturn('id_category');
        $definition->method('getPositionField')->willReturn('position');
        $definition->method('getFirstPosition')->willReturn(0);

        $this->expectException(PositionUpdateException::class);

        (new DoctrinePositionUpdateHandler($connection, 'ps_'))->updatePositions($definition, [3 => 0]);
    }
}

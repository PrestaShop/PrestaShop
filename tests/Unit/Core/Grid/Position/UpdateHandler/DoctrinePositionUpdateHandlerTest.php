<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Position\UpdateHandler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ConnectionException;
use Doctrine\DBAL\Query\QueryBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Position\Exception\PositionUpdateException;
use PrestaShop\PrestaShop\Core\Grid\Position\PositionDefinition;
use PrestaShop\PrestaShop\Core\Grid\Position\UpdateHandler\DoctrinePositionUpdateHandler;
use RuntimeException;

class DoctrinePositionUpdateHandlerTest extends TestCase
{
    public function testPositionsAreCommitted(): void
    {
        $connection = $this->createConnection($this->createQueryBuilder(2));
        $connection->expects($this->once())->method('commit');
        $connection->expects($this->never())->method('rollBack');

        $this->updatePositions($connection);
    }

    public function testFailingUpdateRollsBackTheTransaction(): void
    {
        $connection = $this->createConnection($this->createQueryBuilder(2, 2));
        $connection->expects($this->never())->method('commit');
        $connection->expects($this->once())->method('rollBack');

        $this->expectException(PositionUpdateException::class);
        $this->expectExceptionMessage('Could not update #%i');

        $this->updatePositions($connection);
    }

    public function testFailingCommitIsReportedAsPositionUpdateException(): void
    {
        $connection = $this->createConnection($this->createQueryBuilder(2));
        $connection->method('commit')->willThrowException(new ConnectionException());

        $this->expectException(PositionUpdateException::class);
        $this->expectExceptionMessage('Could not update.');

        $this->updatePositions($connection);
    }

    private function updatePositions(Connection $connection): void
    {
        (new DoctrinePositionUpdateHandler($connection, 'ps_'))->updatePositions(
            new PositionDefinition('carrier', 'id_carrier', 'position'),
            [3 => 0, 5 => 1]
        );
    }

    private function createConnection(QueryBuilder $queryBuilder): Connection&MockObject
    {
        $connection = $this->createPartialMock(
            Connection::class,
            ['beginTransaction', 'commit', 'rollBack', 'createQueryBuilder']
        );
        $connection->expects($this->once())->method('beginTransaction');
        $connection->method('createQueryBuilder')->willReturn($queryBuilder);

        return $connection;
    }

    private function createQueryBuilder(int $expectedStatements, ?int $failingStatement = null): QueryBuilder&MockObject
    {
        $queryBuilder = $this->createMock(QueryBuilder::class);
        foreach (['update', 'set', 'andWhere', 'setParameter'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }

        $statement = 0;
        $queryBuilder
            ->expects($this->exactly($expectedStatements))
            ->method('executeStatement')
            ->willReturnCallback(function () use (&$statement, $failingStatement): int {
                if (++$statement === $failingStatement) {
                    throw new RuntimeException('Statement failed');
                }

                return 1;
            });

        return $queryBuilder;
    }
}

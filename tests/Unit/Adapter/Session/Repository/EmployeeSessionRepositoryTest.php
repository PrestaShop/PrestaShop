<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Session\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Session\Repository\EmployeeSessionRepository;
use PrestaShop\PrestaShop\Core\Domain\Exception\BulkCommandExceptionInterface;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotBulkDeleteEmployeeSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotDeleteEmployeeSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\SessionNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Security\ValueObject\EmployeeSessionId;

class EmployeeSessionRepositoryTest extends TestCase
{
    #[DataProvider('getStoredTokens')]
    public function testGetSessionToken(string|false|null $token): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createQueryBuilder')->willReturn(new QueryBuilder($connection));
        $result = $this->createMock(Result::class);
        $result->expects($this->once())->method('fetchOne')->willReturn($token);
        $connection->expects($this->once())->method('executeQuery')
            ->with(
                'SELECT token FROM ps_employee_session WHERE (id_employee_session = :sessionId) AND (id_employee = :employeeId) LIMIT 1',
                ['sessionId' => 123, 'employeeId' => 42],
                $this->anything(),
                $this->anything(),
            )
            ->willReturn($result);

        $repository = new EmployeeSessionRepository($connection, 'ps_', 24);

        self::assertSame($token, $repository->getSessionToken(123, 42));
    }

    public static function getStoredTokens(): iterable
    {
        yield 'stored token is returned unchanged' => ['AbCdEf'];
        yield 'missing session' => [false];
        yield 'nullable token' => [null];
    }

    public function testBulkDeleteContinuesPastUnknownIdsAndReportsEachFailure(): void
    {
        $notFound = new SessionNotFoundException('EmployeeSession #999999 was not found');
        $cannotDelete = new CannotDeleteEmployeeSessionException('Session #25 could not be deleted');

        $repository = $this->createPartialMock(EmployeeSessionRepository::class, ['delete']);
        $deletedIds = [];
        $repository->expects($this->exactly(4))->method('delete')->willReturnCallback(
            static function (EmployeeSessionId $sessionId) use (&$deletedIds, $notFound, $cannotDelete): void {
                match ($sessionId->getValue()) {
                    999999 => throw $notFound,
                    25 => throw $cannotDelete,
                    default => $deletedIds[] = $sessionId->getValue(),
                };
            }
        );

        try {
            $repository->bulkDelete([
                new EmployeeSessionId(23),
                new EmployeeSessionId(999999),
                new EmployeeSessionId(24),
                new EmployeeSessionId(25),
            ]);
            self::fail('A bulk delete with failed ids must throw');
        } catch (CannotBulkDeleteEmployeeSessionException $e) {
            self::assertInstanceOf(BulkCommandExceptionInterface::class, $e);
            self::assertSame([999999, 25], $e->getSessionIds());
            self::assertSame([$notFound, $cannotDelete], $e->getExceptions());
        }

        // The sessions before and after the unknown id are deleted
        self::assertSame([23, 24], $deletedIds);
    }

    public function testBulkDeleteWithOnlyKnownIdsDoesNotThrow(): void
    {
        $repository = $this->createPartialMock(EmployeeSessionRepository::class, ['delete']);
        $repository->expects($this->exactly(2))->method('delete');

        $repository->bulkDelete([new EmployeeSessionId(23), new EmployeeSessionId(24)]);
    }
}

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
}

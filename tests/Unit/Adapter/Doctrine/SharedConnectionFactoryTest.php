<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Doctrine;

use Doctrine\Bundle\DoctrineBundle\ConnectionFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnectionFactory;

class SharedConnectionFactoryTest extends TestCase
{
    public function testAConnectionToAnotherDatabaseIsLeftToTheDecoratedFactory(): void
    {
        $params = ['host' => 'other-host.invalid', 'dbname' => 'other_database', 'user' => 'other_user'];
        $connection = $this->createMock(Connection::class);

        $decorated = $this->createMock(ConnectionFactory::class);
        $decorated->expects($this->once())
            ->method('createConnection')
            ->with($params, null, null, ['enum' => 'string'])
            ->willReturn($connection);

        $factory = new SharedConnectionFactory($decorated);

        $this->assertSame($connection, $factory->createConnection($params, null, null, ['enum' => 'string']));
    }
}

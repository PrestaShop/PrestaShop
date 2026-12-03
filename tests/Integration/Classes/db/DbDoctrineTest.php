<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\db;

use Db;
use DbDoctrineCore;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DbDoctrineTest extends KernelTestCase
{
    public function testTheMasterDbRunsOnTheKernelConnection(): void
    {
        self::bootKernel();
        $connection = $this->getKernelConnection();

        $db = Db::getInstance();

        $this->assertInstanceOf(DbDoctrineCore::class, $db);
        $this->assertInstanceOf(SharedConnection::class, $connection);
        $this->assertSame($connection, $db->getSharedConnection());
        $this->assertSame($connection->getNativeConnection(), $db->getLink());
    }

    public function testTheConnectionSurvivesAKernelReboot(): void
    {
        self::bootKernel();
        $link = $this->getKernelConnection()->getNativeConnection();

        self::ensureKernelShutdown();
        self::bootKernel();

        $this->assertSame($link, $this->getKernelConnection()->getNativeConnection());
        $this->assertSame($link, Db::getInstance()->getLink());
    }

    public function testALegacyWriteIsPartOfAKernelTransaction(): void
    {
        self::bootKernel();
        $connection = $this->getKernelConnection();
        $name = 'dbdoctrine-' . substr(md5(uniqid('', true)), 0, 8);

        $connection->beginTransaction();
        Db::getInstance()->insert('tag', ['id_lang' => 1, 'name' => $name]);
        $connection->rollBack();

        $this->assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'tag WHERE name = :name',
            ['name' => $name]
        ));
    }

    private function getKernelConnection(): Connection
    {
        return self::getContainer()->get('doctrine.dbal.default_connection');
    }
}

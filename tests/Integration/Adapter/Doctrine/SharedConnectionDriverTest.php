<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Doctrine;

use Db;
use DbDoctrineCore;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnectionDriver;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class SharedConnectionDriverTest extends KernelTestCase
{
    private const LEGACY_ROW = 'PS_TEST_SHARED_CONNECTION_LEGACY';
    private const DOCTRINE_ROW = 'PS_TEST_SHARED_CONNECTION_DOCTRINE';

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    protected function tearDown(): void
    {
        if (Db::getInstance()->getLink()->inTransaction()) {
            Db::getInstance()->execute('ROLLBACK');
        }
        Db::getInstance()->delete('configuration', '`name` IN ("' . self::LEGACY_ROW . '", "' . self::DOCTRINE_ROW . '")');

        parent::tearDown();
    }

    public function testDoctrineAndLegacyDbRunOnOneLink(): void
    {
        $this->assertInstanceOf(DbDoctrineCore::class, Db::getInstance());
        $this->assertSame(Db::getInstance()->getLink(), $this->connection->getNativeConnection());
        $this->assertSame(
            Db::getInstance()->getValue('SELECT CONNECTION_ID()', false),
            $this->connection->fetchOne('SELECT CONNECTION_ID()')
        );
        $this->assertTrue(SharedConnectionDriver::isShared($this->connection));
    }

    public function testTheLinkSurvivesAKernelReboot(): void
    {
        $link = $this->connection->getNativeConnection();

        self::ensureKernelShutdown();
        self::bootKernel();

        $this->assertSame($link, self::getContainer()->get('doctrine.dbal.default_connection')->getNativeConnection());
        $this->assertSame($link, Db::getInstance()->getLink());
    }

    public function testDoctrineTransactionCoversLegacyWrites(): void
    {
        $this->connection->beginTransaction();
        $this->insertLegacyRow();
        $this->connection->rollBack();

        $this->assertFalse($this->rowExists(self::LEGACY_ROW));
    }

    public function testDoctrineRollbackInsideLegacyTransactionKeepsLegacyWrites(): void
    {
        Db::getInstance()->execute('START TRANSACTION');
        $this->insertLegacyRow();
        $this->connection->beginTransaction();
        $this->insertDoctrineRow();
        $this->connection->rollBack();
        Db::getInstance()->execute('COMMIT');

        $this->assertTrue($this->rowExists(self::LEGACY_ROW));
        $this->assertFalse($this->rowExists(self::DOCTRINE_ROW));
    }

    public function testDoctrineCommitInsideLegacyTransactionFollowsLegacyRollback(): void
    {
        Db::getInstance()->execute('START TRANSACTION');
        $this->connection->beginTransaction();
        $this->insertDoctrineRow();
        $this->connection->commit();
        Db::getInstance()->execute('ROLLBACK');

        $this->assertFalse($this->rowExists(self::DOCTRINE_ROW));
    }

    public function testDoctrineCommitAfterLegacyImplicitCommit(): void
    {
        $this->connection->beginTransaction();
        $this->insertDoctrineRow();
        Db::getInstance()->execute('COMMIT');
        $this->connection->commit();

        $this->assertTrue($this->rowExists(self::DOCTRINE_ROW));
    }

    public function testTwoDoctrineConnectionsShareOneTransaction(): void
    {
        $other = $this->createSharedDriverConnection($this->connection->getParams());

        $this->connection->beginTransaction();
        $other->beginTransaction();
        $other->insert(_DB_PREFIX_ . 'configuration', $this->buildRow(self::DOCTRINE_ROW));
        $other->commit();
        $this->connection->rollBack();

        $this->assertSame($this->connection->getNativeConnection(), $other->getNativeConnection());
        $this->assertFalse($this->rowExists(self::DOCTRINE_ROW));
    }

    public function testLegacyDbReusesTheLinkDoctrineOpenedFirst(): void
    {
        $sharedLink = new ReflectionProperty(SharedConnectionDriver::class, 'sharedLink');
        $previousLink = $sharedLink->getValue();
        $instances = Db::$instance;
        $sharedLink->setValue(null, null);
        Db::$instance = [];
        try {
            $link = (new SharedConnectionDriver())->connect($this->connection->getParams())->getNativeConnection();

            $this->assertNotSame($previousLink, $link);
            $this->assertSame($link, Db::getInstance()->getLink());
        } finally {
            $sharedLink->setValue(null, $previousLink);
            Db::$instance = $instances;
        }
    }

    public function testOwnConnectionForAnotherDatabase(): void
    {
        $params = $this->connection->getParams();
        unset($params['dbname']);

        $connection = (new SharedConnectionDriver())->connect($params);

        $this->assertNotSame(Db::getInstance()->getLink(), $connection->getNativeConnection());
        $this->assertFalse(SharedConnectionDriver::isShared($this->createSharedDriverConnection($params)));
    }

    private function createSharedDriverConnection(array $params): Connection
    {
        $configuration = (new Configuration())->setSchemaManagerFactory(new DefaultSchemaManagerFactory());

        return DriverManager::getConnection(array_merge($params, ['driverClass' => SharedConnectionDriver::class]), $configuration);
    }

    private function insertLegacyRow(): void
    {
        Db::getInstance()->insert('configuration', $this->buildRow(self::LEGACY_ROW));
    }

    private function insertDoctrineRow(): void
    {
        $this->connection->insert(_DB_PREFIX_ . 'configuration', $this->buildRow(self::DOCTRINE_ROW));
    }

    private function buildRow(string $name): array
    {
        return [
            'name' => $name,
            'value' => '1',
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ];
    }

    private function rowExists(string $name): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = "' . $name . '"',
            false
        );
    }
}

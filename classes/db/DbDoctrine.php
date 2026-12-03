<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DBALException;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnection;

/**
 * Master Db instance running on the DBAL connection it shares with the Symfony kernels (see SharedConnection).
 */
class DbDoctrineCore extends DbPDO
{
    /**
     * @see DbCore::connect()
     *
     * @return PDO
     *
     * @throws PrestaShopException
     */
    public function connect()
    {
        try {
            $this->link = $this->getSharedConnection()->connectLegacyDb();
        } catch (DBALException $e) {
            throw new PrestaShopException('Link to database cannot be established: ' . $e->getMessage(), 0, $e);
        }

        $this->applySessionSettings();

        return $this->link;
    }

    public function getSharedConnection(): SharedConnection
    {
        return SharedConnection::getInstance(fn () => DriverManager::getConnection($this->getConnectionParameters()));
    }

    private function getConnectionParameters(): array
    {
        $parameters = [
            'driver' => 'pdo_mysql',
            'wrapperClass' => SharedConnection::class,
            'dbname' => $this->database,
            'user' => $this->user,
            'password' => $this->password,
            'charset' => 'utf8mb4',
            'driverOptions' => static::getPDOOptions(5),
        ];

        if (preg_match('/^(.*):([0-9]+)$/', $this->server, $matches)) {
            $parameters['host'] = $matches[1];
            $parameters['port'] = (int) $matches[2];
        } elseif (preg_match('#^.*:(/.*)$#', $this->server, $matches)) {
            $parameters['unix_socket'] = $matches[1];
        } else {
            $parameters['host'] = $this->server;
        }

        return $parameters;
    }
}

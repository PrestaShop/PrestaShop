<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

use Doctrine\DBAL\Driver\Exception as DriverException;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnectionDriver;

/**
 * Master Db instance running on the PDO link the Doctrine driver shares with the Symfony kernels
 * (see SharedConnectionDriver). It opens the link itself when it connects first, in config.inc.php.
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
        $parameters = $this->getConnectionParameters();
        // Settings not loaded yet (installer): nothing to share with
        if (!SharedConnectionDriver::targetsShopDatabase($parameters)) {
            return parent::connect();
        }

        try {
            $this->link = SharedConnectionDriver::getSharedLink($parameters);
        } catch (DriverException $e) {
            throw new PrestaShopException('Link to database cannot be established: ' . $e->getMessage(), 0, $e);
        }

        $this->applySessionSettings();

        return $this->link;
    }

    /**
     * The Doctrine parameters matching this Db, the ones the link is opened with when the legacy Db connects first.
     *
     * @return array<string, mixed>
     */
    private function getConnectionParameters(): array
    {
        $parameters = [
            'dbname' => $this->database,
            'user' => $this->user,
            'password' => $this->password,
            'charset' => 'utf8mb4',
            'driverOptions' => static::getPDOOptions(5),
        ];

        if (preg_match('/^(.*):([0-9]+)$/', $this->server, $matches)) {
            $parameters['host'] = $matches[1];
            $parameters['port'] = (int) $matches[2];
        } elseif (preg_match('#^(.*):(/.*)$#', $this->server, $matches)) {
            $parameters['host'] = $matches[1];
            $parameters['unix_socket'] = $matches[2];
        } else {
            $parameters['host'] = $this->server;
        }

        return $parameters;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Doctrine;

use Db;
use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\PDO\MySQL\Driver;
use PDO;
use PrestaShopException;
use SensitiveParameter;

/**
 * Reuses the legacy Db PDO link when both target the same database, so a request opens a single
 * MySQL connection and Doctrine and legacy code share one session (sql_mode, time zone, transactions).
 */
final class LegacyConnectionDriver extends AbstractMySQLDriver
{
    public function connect(
        #[SensitiveParameter]
        array $params
    ): DriverConnection {
        if ($this->targetsLegacyDatabase($params)) {
            // Not a PDO only without pdo_mysql, which Doctrine requires anyway
            $link = $this->getLegacyLink();
            if ($link instanceof PDO) {
                return new SharedLegacyConnection($link);
            }
        }

        return (new Driver())->connect($params);
    }

    /**
     * Opens the legacy connection when Doctrine connects first, so legacy code reuses it later.
     */
    private function getLegacyLink(): mixed
    {
        try {
            return Db::getInstance()->getLink();
        } catch (PrestaShopException) {
            // Let the native driver report the connection failure as a DBAL exception
            return null;
        }
    }

    private function targetsLegacyDatabase(
        #[SensitiveParameter]
        array $params
    ): bool {
        if (!defined('_DB_SERVER_')) {
            return false;
        }

        $server = $params['host'] ?? '';
        if (!empty($params['port'])) {
            $server .= ':' . $params['port'];
        }

        return $server === _DB_SERVER_
            && ($params['dbname'] ?? null) === _DB_NAME_
            && ($params['user'] ?? null) === _DB_USER_;
    }
}

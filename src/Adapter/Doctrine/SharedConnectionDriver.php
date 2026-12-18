<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\PDO\MySQL\Driver;
use LogicException;
use PDO;
use SensitiveParameter;

/**
 * Doctrine driver owning the MySQL connection of the request, shared by every kernel and by the legacy master Db.
 *
 * The first side to connect opens the PDO link: usually the legacy Db in config.inc.php, before any kernel exists,
 * with parameters built from the shop settings (see DbDoctrineCore), otherwise a kernel with the parameters of
 * doctrine.yml. Every later connection to the shop database gets that same link, so the request runs a single MySQL
 * session (sql_mode, time zone, transactions). Any other database gets a connection of its own.
 *
 * Each kernel still builds its own DBAL Connection on top of the driver, so its middlewares (profiler, logging,
 * session time zone) keep wrapping it.
 */
final class SharedConnectionDriver extends AbstractMySQLDriver
{
    private static ?PDO $sharedLink = null;

    public function connect(
        #[SensitiveParameter]
        array $params
    ): DriverConnection {
        if (!self::targetsShopDatabase($params)) {
            return (new Driver())->connect($params);
        }

        return new SharedLegacyConnection(self::getSharedLink($params));
    }

    /**
     * Returns the link of the shop database, opened with these parameters when no side has connected yet.
     *
     * @throws \Doctrine\DBAL\Driver\Exception when the connection cannot be established
     */
    public static function getSharedLink(
        #[SensitiveParameter]
        array $params
    ): PDO {
        if (!self::targetsShopDatabase($params)) {
            throw new LogicException('Only a connection to the shop database can be shared.');
        }

        if (self::$sharedLink === null) {
            $link = (new Driver())->connect($params)->getNativeConnection();
            if (!$link instanceof PDO) {
                throw new LogicException(sprintf('Expected a PDO link, got %s.', get_debug_type($link)));
            }
            self::$sharedLink = $link;
        }

        return self::$sharedLink;
    }

    /**
     * Whether this connection runs on the link shared with the legacy Db, so that its transactions cover the legacy
     * writes too. It is not when the Doctrine parameters target another server, database or user than the shop
     * settings.
     */
    public static function isShared(Connection $connection): bool
    {
        return self::$sharedLink !== null && $connection->getNativeConnection() === self::$sharedLink;
    }

    public static function targetsShopDatabase(
        #[SensitiveParameter]
        array $params
    ): bool {
        if (!defined('_DB_SERVER_') || !defined('_DB_NAME_') || !defined('_DB_USER_')) {
            return false;
        }

        $server = $params['host'] ?? '';
        if (!empty($params['port'])) {
            $server .= ':' . $params['port'];
        } elseif (!empty($params['unix_socket'])) {
            $server .= ':' . $params['unix_socket'];
        }

        return $server === _DB_SERVER_
            && ($params['dbname'] ?? null) === _DB_NAME_
            && ($params['user'] ?? null) === _DB_USER_;
    }
}

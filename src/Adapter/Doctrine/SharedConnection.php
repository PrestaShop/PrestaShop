<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Doctrine;

use Closure;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use LogicException;
use PDO;
use PrestaShopBundle\Doctrine\DatabaseConnection;
use SensitiveParameter;

/**
 * The DBAL connection of the request, shared by the legacy master Db (DbDoctrine) and the Symfony kernels:
 * whichever side opens it first creates it and the other one reuses it, so both layers run on one physical
 * connection with one transaction state.
 *
 * It is created without middlewares; each kernel then applies its own configuration (see useConfiguration()).
 */
final class SharedConnection extends DatabaseConnection
{
    private static ?self $instance = null;

    private ?PDO $legacyLink = null;

    private ?Driver $bareDriver = null;

    private ?DriverConnection $bareConnection = null;

    /**
     * @param callable(): Connection $create called only when no shared connection exists yet
     */
    public static function getInstance(callable $create): self
    {
        if (self::$instance === null) {
            $connection = $create();
            if (!$connection instanceof self) {
                throw new LogicException(sprintf('The shared connection must be a %s, got %s.', self::class, $connection::class));
            }
            self::$instance = $connection;
        }

        return self::$instance;
    }

    /**
     * Returns the native connection the legacy Db runs on, which this connection then keeps open.
     */
    public function connectLegacyDb(): PDO
    {
        $link = $this->getNativeConnection();
        if (!$link instanceof PDO) {
            throw new LogicException(sprintf('Expected the shared connection to be backed by PDO, got %s.', get_debug_type($link)));
        }

        return $this->legacyLink = $link;
    }

    /**
     * Applies the configuration of the kernel now using this connection: its middlewares (query logging, profiler,
     * session time zone) wrap the connection, already open or not, and replace those of a previous kernel.
     */
    public function useConfiguration(Configuration $configuration, ?EventManager $eventManager = null): void
    {
        // Still the bare ones the first time, the connection being created without middlewares
        $bareDriver = $this->bareDriver ??= $this->_driver;
        $this->bareConnection ??= $this->_conn;

        $this->_config = $configuration;
        if ($eventManager !== null) {
            $this->_eventManager = $eventManager;
        }
        $this->configureDriver($bareDriver);

        if ($this->bareConnection !== null) {
            $this->_conn = $this->_driver->connect($this->getParams());
        }
    }

    /**
     * Kept open once the legacy Db holds it (when a kernel shuts down, for instance): reconnecting would split
     * the two layers onto different connections. Before that, closing is still needed, DBAL closes the
     * database-less connection it opens to detect the server version of a database not created yet.
     */
    public function close()
    {
        if ($this->isConnected() && $this->getNativeConnection() === $this->legacyLink) {
            return;
        }

        $this->bareConnection = null;
        parent::close();
        if ($this->bareDriver !== null) {
            $this->configureDriver($this->bareDriver);
        }
    }

    /**
     * Wraps the bare driver in the middlewares of the configuration: it hands them the open bare connection, or
     * records the one it opens.
     */
    private function configureDriver(Driver $bareDriver): void
    {
        if ($this->bareConnection !== null) {
            $driver = new class($bareDriver, $this->bareConnection) extends AbstractDriverMiddleware {
                public function __construct(Driver $driver, private readonly DriverConnection $connection)
                {
                    parent::__construct($driver);
                }

                public function connect(
                    #[SensitiveParameter]
                    array $params
                ): DriverConnection {
                    return $this->connection;
                }
            };
        } else {
            $driver = new class($bareDriver, function (DriverConnection $connection): void {
                $this->bareConnection = $connection;
            }) extends AbstractDriverMiddleware {
                /**
                 * @param Closure(DriverConnection): void $record
                 */
                public function __construct(Driver $driver, private readonly Closure $record)
                {
                    parent::__construct($driver);
                }

                public function connect(
                    #[SensitiveParameter]
                    array $params
                ): DriverConnection {
                    $connection = parent::connect($params);
                    ($this->record)($connection);

                    return $connection;
                }
            };
        }

        foreach ($this->_config->getMiddlewares() as $middleware) {
            $driver = $middleware->wrap($driver);
        }

        $this->_driver = $driver;
    }
}

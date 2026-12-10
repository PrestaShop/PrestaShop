<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Doctrine;

use Doctrine\Bundle\DoctrineBundle\ConnectionFactory;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;

/**
 * Gives the kernels the connection the legacy Db already runs on (see SharedConnection) when they target
 * the shop database, instead of opening a second one.
 */
final class SharedConnectionFactory
{
    public function __construct(
        private readonly ConnectionFactory $decorated,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, string> $mappingTypes
     */
    public function createConnection(array $params, ?Configuration $config = null, ?EventManager $eventManager = null, array $mappingTypes = []): Connection
    {
        if (!$this->targetsShopDatabase($params)) {
            return $this->decorated->createConnection($params, $config, $eventManager, $mappingTypes);
        }

        // Created without the kernel configuration, which useConfiguration() applies for every kernel using it
        $connection = SharedConnection::getInstance(fn () => $this->decorated->createConnection(
            array_merge($params, ['wrapperClass' => SharedConnection::class]),
            null,
            $eventManager
        ));
        $connection->useConfiguration($config ?? new Configuration(), $eventManager);

        // Not applied yet when the legacy Db created the connection
        foreach ($mappingTypes as $databaseType => $doctrineType) {
            $connection->getDatabasePlatform()->registerDoctrineTypeMapping($databaseType, $doctrineType);
        }

        return $connection;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function targetsShopDatabase(array $params): bool
    {
        if (!defined('_DB_SERVER_') || !defined('_DB_NAME_') || !defined('_DB_USER_')) {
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

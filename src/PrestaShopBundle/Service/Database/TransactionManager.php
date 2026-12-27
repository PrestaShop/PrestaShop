<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Service\Database;

use Doctrine\ORM\EntityManager;
use PrestaShop\PrestaShop\Adapter\Doctrine\SharedConnectionDriver;
use PrestaShop\PrestaShop\Core\Exception\DatabaseException;
use PrestaShop\PrestaShop\Core\Repository\TransactionManagerInterface;
use Throwable;

class TransactionManager implements TransactionManagerInterface
{
    /**
     * @var EntityManager
     */
    private $entityManager;

    /**
     * @param EntityManager $entityManager
     */
    public function __construct(EntityManager $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * {@inheritdoc}
     */
    public function rollback(): void
    {
        $this->entityManager->rollback();
    }

    /**
     * {@inheritdoc}
     */
    public function commit(): void
    {
        $this->entityManager->commit();
    }

    /**
     * {@inheritdoc}
     */
    public function beginTransaction(): void
    {
        $this->entityManager->beginTransaction();
    }

    /**
     * Driven on the connection rather than with EntityManager::wrapInTransaction(), which closes the manager on any
     * failure: handlers throw domain exceptions as ordinary control flow, and the rest of the request must keep a
     * usable manager. Legacy Db writes take part too, the legacy Db running on the same connection: when it does not
     * (Doctrine configured for another server, database or user), it refuses to run rather than roll back half the
     * writes.
     *
     * {@inheritdoc}
     *
     * @throws DatabaseException when the connection is not shared with the legacy Db
     */
    public function executeInTransaction(callable $func): mixed
    {
        $connection = $this->entityManager->getConnection();
        if (!SharedConnectionDriver::isShared($connection)) {
            throw new DatabaseException('Cannot run in a transaction: the Doctrine connection is not shared with the legacy Db, whose writes would not be part of it.');
        }

        $connection->beginTransaction();

        try {
            $result = $func($this->entityManager);
            $this->entityManager->flush();
            $connection->commit();

            return $result;
        } catch (Throwable $throwable) {
            try {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            } catch (Throwable) {
                // Nothing left to roll back after an implicit commit (DDL): the original failure is what matters
            }

            throw $throwable;
        }
    }
}

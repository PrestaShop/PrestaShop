<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Service\Database;

use Doctrine\ORM\EntityManager;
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
     * usable manager. Legacy Db writes take part too, since the legacy Db runs on the same connection.
     *
     * {@inheritdoc}
     */
    public function executeInTransaction(callable $func): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $result = $func($this->entityManager);
            $this->entityManager->flush();
            $connection->commit();

            return $result;
        } catch (Throwable $throwable) {
            // A DDL statement commits implicitly on MySQL, so the transaction may already be gone
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $throwable;
        }
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Session\Repository;

use DateInterval;
use DateTime;
use Doctrine\DBAL\Connection;
use EmployeeSession;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotBulkDeleteEmployeeSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotClearEmployeeSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\CannotDeleteEmployeeSessionException;
use PrestaShop\PrestaShop\Core\Domain\Security\Exception\SessionNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Security\ValueObject\EmployeeSessionId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;

/**
 * Methods to access data storage for Employee session
 */
class EmployeeSessionRepository extends AbstractObjectModelRepository
{
    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var string
     */
    private $dbPrefix;

    /**
     * @var int
     */
    private $cookieLifetime;

    /**
     * @param Connection $connection
     * @param string $dbPrefix
     * @param int $cookieLifetime
     */
    public function __construct(
        Connection $connection,
        string $dbPrefix,
        int $cookieLifetime
    ) {
        $this->connection = $connection;
        $this->dbPrefix = $dbPrefix;
        $this->cookieLifetime = $cookieLifetime;
    }

    /**
     * @param EmployeeSessionId $sessionId
     *
     * @return EmployeeSession
     */
    public function get(EmployeeSessionId $sessionId): EmployeeSession
    {
        /** @var EmployeeSession $session */
        $session = $this->getObjectModel(
            $sessionId->getValue(),
            EmployeeSession::class,
            SessionNotFoundException::class
        );

        return $session;
    }

    /**
     * Returns false when no session belongs to this employee, or the stored token (which may be null).
     */
    public function getSessionToken(int $sessionId, int $employeeId): string|false|null
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('token')
            ->from($this->dbPrefix . 'employee_session')
            ->where('id_employee_session = :sessionId')
            ->andWhere('id_employee = :employeeId')
            ->setParameter('sessionId', $sessionId)
            ->setParameter('employeeId', $employeeId)
            ->setMaxResults(1);

        return $qb->executeQuery()->fetchOne();
    }

    /**
     * @param EmployeeSessionId $employeeSessionId
     */
    public function delete(EmployeeSessionId $employeeSessionId): void
    {
        $this->deleteObjectModel($this->get($employeeSessionId), CannotDeleteEmployeeSessionException::class);
    }

    /**
     * @param array $employeeSessionIds
     *
     * @throws CannotBulkDeleteEmployeeSessionException
     */
    public function bulkDelete(array $employeeSessionIds): void
    {
        $failedIds = [];
        $exceptions = [];
        foreach ($employeeSessionIds as $employeeSessionId) {
            // An unknown id must not stop the loop: the sessions before it are already deleted
            try {
                $this->delete($employeeSessionId);
            } catch (CannotDeleteEmployeeSessionException|SessionNotFoundException $e) {
                $failedIds[] = $employeeSessionId->getValue();
                $exceptions[] = $e;
            }
        }

        if (empty($failedIds)) {
            return;
        }

        throw new CannotBulkDeleteEmployeeSessionException(
            $failedIds,
            sprintf('Failed to delete following employees sessions: "%s"', implode(', ', $failedIds)),
            0,
            null,
            $exceptions
        );
    }

    /**
     * Clear outdated employee sessions
     *
     * @return void
     *
     * @throws CannotClearEmployeeSessionException
     */
    public function clearOutdatedSessions(): void
    {
        try {
            $date = new DateTime();
            $date->sub(new DateInterval('PT' . $this->cookieLifetime . 'H'));

            $qb = $this->connection->createQueryBuilder();
            $qb->delete($this->dbPrefix . 'employee_session')
                ->where('date_upd <= :dateUpdated')
                ->setParameter('dateUpdated', $date->format('Y-m-d H:i:s'));

            $qb->executeStatement();
        } catch (CoreException) {
            throw new CannotClearEmployeeSessionException();
        }
    }
}

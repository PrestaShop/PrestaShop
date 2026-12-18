<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Order;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Serializes order creation for one cart and reserves generated references across carts.
 *
 * "Has an order already been placed with this cart?" followed by the INSERT is a check-then-act
 * sequence: without exclusion, N concurrent checkouts of the same cart all pass the check and
 * all create an order. A MySQL named lock is used rather than a Symfony lock store because it is
 * shared by every web node of the shop and needs no schema change.
 */
final class OrderCreationLock
{
    /** @var array<int, string> Reference lock names indexed by cart ID */
    private array $referenceLocks = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
        private readonly int $waitTimeoutInSeconds = 10,
    ) {
    }

    /**
     * Blocks up to the configured timeout while another request holds the lock for this cart.
     *
     * @return bool false when the lock could not be obtained in time
     */
    public function acquire(int $cartId): bool
    {
        $result = $this->connection->fetchOne(
            'SELECT GET_LOCK(?, ?)',
            [$this->lockName($cartId), $this->waitTimeoutInSeconds],
            [ParameterType::STRING, ParameterType::INTEGER]
        );

        return (int) $result === 1;
    }

    /**
     * Reserves one unused reference for all orders created while the cart lock is held.
     */
    public function reserveReference(int $cartId, string $reference): bool
    {
        // Scope the lock to the orders table and fit long references into MySQL's 64-character limit
        $lockName = 'order_reference_' . md5($this->connection->getDatabase() . $this->dbPrefix . ':' . mb_strtoupper(rtrim($reference)));

        // Named locks are reentrant on the same connection
        if (isset($this->referenceLocks[$cartId])) {
            return $this->referenceLocks[$cartId] === $lockName;
        }

        // Try another candidate immediately if another cart is creating an order with this reference
        if (in_array($lockName, $this->referenceLocks, true) || (int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [$lockName]) !== 1) {
            return false;
        }

        // Check the orders table while holding the lock and release it on a collision or query failure
        $available = false;
        try {
            $available = false === $this->connection->fetchOne('SELECT 1 FROM `' . $this->dbPrefix . 'orders` WHERE `reference` = ? LIMIT 1', [$reference]);
            if ($available) {
                $this->referenceLocks[$cartId] = $lockName;
            }

            return $available;
        } finally {
            if (!$available) {
                $this->connection->executeQuery('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
        }
    }

    /**
     * Releases the cart and its generated reference after checkout succeeds or fails.
     */
    public function release(int $cartId): void
    {
        // Release the cart even if releasing the reference fails
        try {
            if (isset($this->referenceLocks[$cartId])) {
                $this->connection->executeQuery('SELECT RELEASE_LOCK(?)', [$this->referenceLocks[$cartId]]);
                unset($this->referenceLocks[$cartId]);
            }
        } finally {
            $this->connection->executeQuery('SELECT RELEASE_LOCK(?)', [$this->lockName($cartId)]);
        }
    }

    /**
     * Named locks are server-wide, so the name is scoped to this shop's database and prefix.
     */
    private function lockName(int $cartId): string
    {
        return sprintf(
            'order_creation_%s_%d',
            md5($this->connection->getDatabase() . $this->dbPrefix),
            $cartId
        );
    }
}

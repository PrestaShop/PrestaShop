<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Image;

use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use Psr\Cache\CacheException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\Exception\ExceptionInterface as LockException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * Stores one thumbnail run. Callers hold the same lock throughout each operation,
 * including the image writes between beginBatch() and completeBatch().
 */
final class ThumbnailRegenerationStorage
{
    private const INACTIVITY_TIMEOUT = 900;
    private const STATE_KEY = 'state';
    private const ORIGINALS_KEY = 'originals';
    private const THUMBNAILS_KEY = 'thumbnails';
    private const STATUSES = ['running', 'finished', 'cancelled', 'failed'];

    private ?LockInterface $lock = null;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly LockFactory $lockFactory,
    ) {
    }

    /**
     * The caller releases this lock in finally; expiry never revokes a held flock.
     */
    public function acquire(): LockInterface
    {
        if ($this->lock !== null && $this->lock->isAcquired()) {
            throw new RegenerateThumbnailsException('Thumbnail regeneration is already running.', RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);
        }

        try {
            $lock = $this->lockFactory->createLock('thumbnail-regeneration');

            if (!$lock->acquire()) {
                throw new RegenerateThumbnailsException('Thumbnail regeneration is already running.', RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING);
            }
        } catch (LockException $e) {
            throw new RegenerateThumbnailsException('Unable to lock thumbnail regeneration.', RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e);
        }

        $this->lock = $lock;

        return $lock;
    }

    /**
     * The optional employee ID exposes a cancellable run only to its owner at batch start.
     * Synchronous regeneration omits it and needs no progress record.
     */
    public function assertAvailable(?int $employeeId = null): void
    {
        $state = $this->readState();

        if ($state !== null && !$this->isExpired($state) && $state['status'] === 'running') {
            throw new RegenerateThumbnailsException(
                'A thumbnail regeneration run is reserved.',
                RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING,
                null,
                $employeeId !== null && $state['employeeId'] === $employeeId ? $state['runId'] : null,
            );
        }
    }

    /**
     * Reserve a run without touching images. A duplicate request reuses the
     * unexpired record only for the same owner, context and selection.
     */
    public function start(
        string $requestId,
        int $employeeId,
        array $context,
        array $selection,
    ): array {
        $state = $this->readState();

        if ($employeeId <= 0 || $requestId === '') {
            throw new RegenerateThumbnailsException('Invalid thumbnail run owner or request.', RegenerateThumbnailsException::PROCESS_FORBIDDEN);
        }

        if ($state !== null && $state['requestId'] === $requestId) {
            $this->assertOwner($state, $employeeId);

            if ($this->isExpired($state)) {
                throw new RegenerateThumbnailsException('The thumbnail run has expired.', RegenerateThumbnailsException::PROCESS_NOT_FOUND);
            }

            if ($state['context'] !== $context || $state['selection'] !== $selection) {
                throw new RegenerateThumbnailsException('The thumbnail start request has changed.', RegenerateThumbnailsException::INVALID_SEQUENCE);
            }

            return $state;
        }

        // A new request may replace an expired or terminal run, but not an active one.
        $this->assertAvailable($employeeId);

        try {
            $cleared = $this->cache->clear();
        } catch (CacheException $e) {
            throw new RegenerateThumbnailsException('Unable to clear thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e);
        }

        if (!$cleared) {
            throw new RegenerateThumbnailsException('Unable to clear thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }

        $state = [
            'version' => 1,
            'runId' => bin2hex(random_bytes(16)),
            'requestId' => $requestId,
            'employeeId' => $employeeId,
            'context' => $context,
            'selection' => $selection,
            'lastActivity' => time(),
            'status' => 'running',
            'sequence' => 0,
            'inProgress' => false,
            'progress' => [],
            'result' => [],
        ];

        $this->write(self::STATE_KEY, $state);

        return $state;
    }

    /**
     * Return completed duplicates or terminal results without image work.
     * Otherwise persist the in-progress marker before returning to the caller.
     */
    public function beginBatch(
        string $runId,
        int $employeeId,
        array $context,
        int $sequence,
    ): array {
        $state = $this->requireState($runId, $employeeId);

        // Image operations may have occurred without a saved checkpoint.
        // Reject the interrupted run rather than risk repeating those operations.
        if ($state['inProgress']) {
            $this->failAndThrow($state, 'The previous thumbnail batch did not complete.', RegenerateThumbnailsException::PROCESS_INTERRUPTED);
        }

        if (
            $sequence > 0
            && (
                $sequence === $state['sequence']
                || ($state['status'] !== 'running' && $sequence === $state['sequence'] + 1)
            )
        ) {
            return $state;
        }

        if ($state['status'] !== 'running' || $sequence !== $state['sequence'] + 1) {
            throw new RegenerateThumbnailsException('Invalid thumbnail batch sequence.', RegenerateThumbnailsException::INVALID_SEQUENCE);
        }

        if ($state['context'] !== $context) {
            $this->failAndThrow($state, 'The thumbnail run context has changed.', RegenerateThumbnailsException::CONTEXT_CHANGED);
        }

        $state['sequence'] = $sequence;
        $state['inProgress'] = true;

        $this->write(self::STATE_KEY, $state);

        return $state;
    }

    /**
     * Progress is separate from protocol fields so the processor cannot replace
     * ownership or sequence. Failed saves leave the previously persisted marker.
     */
    public function completeBatch(
        string $runId,
        int $employeeId,
        int $sequence,
        array $progress,
        array $result,
        string $status = 'running',
    ): array {
        // A running batch may legitimately outlive the inactivity timeout.
        $state = $this->requireState($runId, $employeeId, false);

        if (
            !$state['inProgress']
            || $state['sequence'] !== $sequence
            || !in_array($status, ['running', 'finished', 'failed'], true)
        ) {
            throw new RegenerateThumbnailsException('Invalid thumbnail batch completion.', RegenerateThumbnailsException::INVALID_SEQUENCE);
        }

        $state['progress'] = $progress;
        $state['result'] = $result;
        $state['status'] = $status;
        $state['inProgress'] = false;
        $state['lastActivity'] = time();

        if ($status !== 'running') {
            $this->clearLists();
        }

        $this->write(self::STATE_KEY, $state);

        return $state;
    }

    /**
     * Cancellation needs ownership, not the original shop/configuration context.
     */
    public function cancel(string $runId, int $employeeId): array
    {
        $state = $this->requireState($runId, $employeeId);

        if ($state['status'] === 'cancelled') {
            return $state;
        }

        if ($state['status'] !== 'running') {
            throw new RegenerateThumbnailsException('The thumbnail run has already stopped.', RegenerateThumbnailsException::INVALID_SEQUENCE);
        }

        $state['status'] = 'cancelled';
        $state['inProgress'] = false;
        $state['result'] = ['status' => 'cancelled', 'errorCode' => 0, 'errors' => []];
        $state['lastActivity'] = time();

        $this->clearLists();
        $this->write(self::STATE_KEY, $state);

        return $state;
    }

    /**
     * Only the current domain's immutable work lists are retained.
     *
     * @param string[] $originals
     * @param string[] $thumbnails
     */
    public function storeLists(array $originals, array $thumbnails): void
    {
        $this->assertLocked();

        $this->write(self::ORIGINALS_KEY, $originals);
        $this->write(self::THUMBNAILS_KEY, $thumbnails);
    }

    /**
     * Missing lists must never be reconstructed after deletion has started.
     *
     * @return array{originals: string[], thumbnails: string[]}
     */
    public function loadLists(): array
    {
        $this->assertLocked();

        return [
            'originals' => $this->read(self::ORIGINALS_KEY) ?? throw new RegenerateThumbnailsException('Missing thumbnail originals list.', RegenerateThumbnailsException::STATE_STORAGE_ERROR),
            'thumbnails' => $this->read(self::THUMBNAILS_KEY) ?? throw new RegenerateThumbnailsException('Missing thumbnail deletion list.', RegenerateThumbnailsException::STATE_STORAGE_ERROR),
        ];
    }

    /**
     * Never delete lock files when cleaning up the state pool.
     */
    public function clearLists(): void
    {
        $this->assertLocked();

        try {
            $deleted = $this->cache->deleteItems([self::ORIGINALS_KEY, self::THUMBNAILS_KEY]);
        } catch (CacheException $e) {
            throw new RegenerateThumbnailsException('Unable to remove thumbnail work lists.', RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e);
        }

        if (!$deleted) {
            throw new RegenerateThumbnailsException('Unable to remove thumbnail work lists.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }
    }

    /**
     * Persist the terminal failure before rejecting the request; storage errors take precedence.
     */
    private function failAndThrow(array $state, string $message, int $errorCode): never
    {
        $state['status'] = 'failed';
        $state['inProgress'] = false;
        $state['result'] = ['status' => 'failed', 'errorCode' => $errorCode, 'errors' => [$message]];
        $state['lastActivity'] = time();

        $this->clearLists();
        $this->write(self::STATE_KEY, $state);

        throw new RegenerateThumbnailsException($message, $errorCode);
    }

    /**
     * Malformed hits are errors. An adapter may report unreadable data as a miss;
     * requireState() still rejects continuation without the current record.
     * Context, selection, progress and result are opaque caller payloads;
     * the remaining fields belong to the storage protocol.
     *
     * @return array{
     *     version: int, runId: string, requestId: string, employeeId: int,
     *     context: array, selection: array, lastActivity: int,
     *     status: 'running'|'finished'|'cancelled'|'failed', sequence: int, inProgress: bool,
     *     progress: array, result: array
     * }|null
     */
    private function readState(): ?array
    {
        $this->assertLocked();

        $state = $this->read(self::STATE_KEY);

        if ($state === null) {
            return null;
        }

        if (
            ($state['version'] ?? null) !== 1
            || !isset(
                $state['runId'],
                $state['requestId'],
                $state['employeeId'],
                $state['context'],
                $state['selection'],
                $state['lastActivity'],
                $state['status'],
                $state['sequence'],
                $state['inProgress'],
                $state['progress'],
                $state['result']
            )
            || !is_string($state['runId'])
            || !is_string($state['requestId'])
            || !is_int($state['employeeId'])
            || !is_array($state['context'])
            || !is_array($state['selection'])
            || !is_int($state['lastActivity'])
            || !in_array($state['status'], self::STATUSES, true)
            || !is_int($state['sequence'])
            || !is_bool($state['inProgress'])
            || !is_array($state['progress'])
            || !is_array($state['result'])
        ) {
            throw new RegenerateThumbnailsException('Invalid thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }

        return $state;
    }

    /**
     * State lookups never recreate a missing or expired run.
     */
    private function requireState(string $runId, int $employeeId, bool $checkExpiry = true): array
    {
        $state = $this->readState();

        if ($state === null || $state['runId'] !== $runId || ($checkExpiry && $this->isExpired($state))) {
            throw new RegenerateThumbnailsException('The thumbnail run is missing or expired.', RegenerateThumbnailsException::PROCESS_NOT_FOUND);
        }

        $this->assertOwner($state, $employeeId);

        return $state;
    }

    /**
     * All state access participates in the lock, including reads and cleanup.
     */
    private function assertLocked(): void
    {
        if ($this->lock === null || !$this->lock->isAcquired()) {
            throw new RegenerateThumbnailsException('Thumbnail state requires the regeneration lock.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }
    }

    /**
     * Bind runs to employees without depending on an HTTP session.
     */
    private function assertOwner(array $state, int $employeeId): void
    {
        if ($state['employeeId'] !== $employeeId) {
            throw new RegenerateThumbnailsException('The thumbnail run belongs to another employee.', RegenerateThumbnailsException::PROCESS_FORBIDDEN);
        }
    }

    /**
     * Logical expiration also applies to the last terminal response.
     */
    private function isExpired(array $state): bool
    {
        return time() - $state['lastActivity'] >= self::INACTIVITY_TIMEOUT;
    }

    /**
     * Cache entries contain arrays only, never persisted entities or resources.
     */
    private function read(string $key): ?array
    {
        try {
            $item = $this->cache->getItem($key);

            if (!$item->isHit()) {
                return null;
            }

            $value = $item->get();
        } catch (CacheException $e) {
            throw new RegenerateThumbnailsException('Unable to read thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e);
        }

        if (!is_array($value)) {
            throw new RegenerateThumbnailsException('Invalid thumbnail cache entry.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }

        return $value;
    }

    /**
     * Lists and markers must not expire independently of the run's logical lease.
     */
    private function write(string $key, array $value): void
    {
        try {
            $item = $this->cache->getItem($key);
            $item->set($value)->expiresAfter(null);
            $saved = $this->cache->save($item);
        } catch (CacheException $e) {
            throw new RegenerateThumbnailsException('Unable to save thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR, $e);
        }

        if (!$saved) {
            throw new RegenerateThumbnailsException('Unable to save thumbnail state.', RegenerateThumbnailsException::STATE_STORAGE_ERROR);
        }
    }
}

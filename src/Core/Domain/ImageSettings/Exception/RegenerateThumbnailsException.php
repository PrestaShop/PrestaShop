<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception;

use PrestaShop\PrestaShop\Core\Domain\Exception\DomainException;
use Throwable;

/**
 * Base exception for Image regeneration
 */
class RegenerateThumbnailsException extends DomainException
{
    public const PROCESS_ALREADY_RUNNING = 1;
    public const PROCESS_NOT_FOUND = 2;
    public const PROCESS_FORBIDDEN = 3;
    public const INVALID_SEQUENCE = 4;
    public const PROCESS_INTERRUPTED = 5;
    public const STATE_STORAGE_ERROR = 6;
    public const CONTEXT_CHANGED = 7;

    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        private readonly ?string $cancellableRunId = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getCancellableRunId(): ?string
    {
        return $this->cancellableRunId;
    }
}

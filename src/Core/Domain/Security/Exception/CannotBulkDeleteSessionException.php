<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Security\Exception;

use PrestaShop\PrestaShop\Core\Domain\Exception\BulkCommandExceptionInterface;
use Throwable;

/**
 * Class CannotBulkDeleteSessionException is a base exception for security sessions context.
 *
 * It carries the ids that could not be deleted and the exception raised for each of them,
 * so the sessions that were deleted and the ones that failed can be reported per id.
 */
class CannotBulkDeleteSessionException extends SessionException implements BulkCommandExceptionInterface
{
    /**
     * @var array<int, int>
     */
    private $sessionIds;

    /**
     * @var Throwable[]
     */
    private array $exceptions;

    /**
     * @param array<int, int> $sessionIds
     * @param string $message
     * @param int $code
     * @param Throwable|null $previous
     * @param Throwable[] $exceptions the exception raised for each failed id
     */
    public function __construct(
        array $sessionIds,
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        array $exceptions = []
    ) {
        parent::__construct($message, $code, $previous);

        $this->sessionIds = $sessionIds;
        $this->exceptions = $exceptions;
    }

    /**
     * {@inheritdoc}
     */
    public function getExceptions(): array
    {
        return $this->exceptions;
    }

    /**
     * @return array<int, int>
     */
    public function getSessionIds(): array
    {
        return $this->sessionIds;
    }
}

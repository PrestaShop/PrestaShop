<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity;

use Psr\Log\LoggerInterface;
use Throwable;

final class BusinessEntityAuditTrail
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function logCreation(int $businessEntityId): void
    {
        $this->log('Business entity created successfully', $businessEntityId);
    }

    /**
     * @param array<string, array{old: mixed, new: mixed}> $modifiedFields
     */
    public function logUpdate(int $businessEntityId, array $modifiedFields): void
    {
        $this->log($this->formatUpdateMessage($modifiedFields), $businessEntityId);
    }

    private function log(string $message, int $businessEntityId): void
    {
        try {
            $this->logger->info(
                $message,
                [
                    'object_type' => 'BusinessEntity',
                    'object_id' => $businessEntityId,
                    'allow_duplicate' => true,
                ]
            );
        } catch (Throwable) {
        }
    }

    /**
     * @param array<string, array{old: mixed, new: mixed}> $modifiedFields
     */
    private function formatUpdateMessage(array $modifiedFields): string
    {
        $baseMessage = 'Business entity updated successfully';
        $encodedFields = json_encode($modifiedFields, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);

        return false === $encodedFields ? $baseMessage : $baseMessage . ' ' . $encodedFields;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;

final class BusinessEntityIdentifierData
{
    public const MAX_VALUE_LENGTH = 255;

    private readonly int $businessIdentifierId;

    private readonly string $value;

    /**
     * @throws BusinessEntityIdentifierConstraintException
     */
    public function __construct(int $businessIdentifierId, string $value)
    {
        $value = trim($value);
        $this->assertIdIsGreaterThanZero($businessIdentifierId);
        $this->assertValueIsUsable($value);

        $this->businessIdentifierId = $businessIdentifierId;
        $this->value = $value;
    }

    public function getBusinessIdentifierId(): int
    {
        return $this->businessIdentifierId;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * @throws BusinessEntityIdentifierConstraintException
     */
    private function assertIdIsGreaterThanZero(int $businessIdentifierId): void
    {
        if (0 >= $businessIdentifierId) {
            throw new BusinessEntityIdentifierConstraintException(
                sprintf('Business identifier id %d is invalid.', $businessIdentifierId),
                BusinessEntityIdentifierConstraintException::INVALID_ID
            );
        }
    }

    /**
     * @throws BusinessEntityIdentifierConstraintException
     */
    private function assertValueIsUsable(string $value): void
    {
        if ('' === $value) {
            throw new BusinessEntityIdentifierConstraintException(
                'A business identifier value cannot be empty.',
                BusinessEntityIdentifierConstraintException::EMPTY_VALUE
            );
        }

        if (self::MAX_VALUE_LENGTH < mb_strlen($value)) {
            throw new BusinessEntityIdentifierConstraintException(
                sprintf('A business identifier value cannot be longer than %d characters.', self::MAX_VALUE_LENGTH),
                BusinessEntityIdentifierConstraintException::TOO_LONG_VALUE
            );
        }
    }
}

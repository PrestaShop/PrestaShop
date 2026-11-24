<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult;

final class DuplicateBusinessIdentifier
{
    public function __construct(
        private readonly string $businessIdentifierLabel,
        private readonly string $value,
        private readonly string $businessEntityName,
    ) {
    }

    public function getBusinessIdentifierLabel(): string
    {
        return $this->businessIdentifierLabel;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getBusinessEntityName(): string
    {
        return $this->businessEntityName;
    }
}

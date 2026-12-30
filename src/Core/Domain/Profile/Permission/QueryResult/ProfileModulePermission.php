<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult;

final class ProfileModulePermission
{
    public function __construct(
        private readonly int $moduleId,
        private readonly string $technicalName,
        private readonly bool $read,
        private readonly bool $update,
        private readonly bool $delete,
    ) {
    }

    public function getModuleId(): int
    {
        return $this->moduleId;
    }

    public function getTechnicalName(): string
    {
        return $this->technicalName;
    }

    public function getRead(): bool
    {
        return $this->read;
    }

    public function getUpdate(): bool
    {
        return $this->update;
    }

    public function getDelete(): bool
    {
        return $this->delete;
    }
}

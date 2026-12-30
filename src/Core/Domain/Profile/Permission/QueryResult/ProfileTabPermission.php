<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult;

final class ProfileTabPermission
{
    public function __construct(
        private readonly int $tabId,
        private readonly string $className,
        private readonly bool $create,
        private readonly bool $read,
        private readonly bool $update,
        private readonly bool $delete,
    ) {
    }

    public function getTabId(): int
    {
        return $this->tabId;
    }

    public function getClassName(): string
    {
        return $this->className;
    }

    public function getCreate(): bool
    {
        return $this->create;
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

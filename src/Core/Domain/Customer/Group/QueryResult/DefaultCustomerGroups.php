<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult;

/**
 * The name of a default group that no longer exists is empty.
 */
final class DefaultCustomerGroups
{
    public function __construct(
        private readonly int $visitorsGroupId,
        private readonly string $visitorsGroupName,
        private readonly int $guestsGroupId,
        private readonly string $guestsGroupName,
        private readonly int $customersGroupId,
        private readonly string $customersGroupName,
    ) {
    }

    public function getVisitorsGroupId(): int
    {
        return $this->visitorsGroupId;
    }

    public function getVisitorsGroupName(): string
    {
        return $this->visitorsGroupName;
    }

    public function getGuestsGroupId(): int
    {
        return $this->guestsGroupId;
    }

    public function getGuestsGroupName(): string
    {
        return $this->guestsGroupName;
    }

    public function getCustomersGroupId(): int
    {
        return $this->customersGroupId;
    }

    public function getCustomersGroupName(): string
    {
        return $this->customersGroupName;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetDefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryHandler\GetDefaultCustomerGroupsHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\DefaultCustomerGroups;

#[AsQueryHandler]
final class GetDefaultCustomerGroupsHandler implements GetDefaultCustomerGroupsHandlerInterface
{
    public function __construct(
        private readonly GroupRepository $groupRepository,
    ) {
    }

    public function handle(GetDefaultCustomerGroups $query): DefaultCustomerGroups
    {
        $defaultGroupIds = $this->groupRepository->getDefaultGroupIds($query->getShopConstraint());
        // A default group can point to a deleted group (deleted from another shop context through the legacy page)
        $names = $this->groupRepository->getNames(array_values($defaultGroupIds), $query->getLanguageId()->getValue());

        return new DefaultCustomerGroups(
            $defaultGroupIds['visitors'],
            $names[$defaultGroupIds['visitors']] ?? '',
            $defaultGroupIds['guests'],
            $names[$defaultGroupIds['guests']] ?? '',
            $defaultGroupIds['customers'],
            $names[$defaultGroupIds['customers']] ?? ''
        );
    }
}

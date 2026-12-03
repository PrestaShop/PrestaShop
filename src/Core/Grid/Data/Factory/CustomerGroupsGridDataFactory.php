<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Grid\Data\Factory;

use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\DefaultCustomerGroupsRepository;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

/**
 * Flags the default customer groups as unremovable, so the grid hides their delete action and bulk checkbox.
 * The default groups of every shop are flagged, like the delete handlers refuse them whatever the context shop.
 */
final class CustomerGroupsGridDataFactory implements GridDataFactoryInterface
{
    public function __construct(
        private readonly GridDataFactoryInterface $customerGroupsDataFactory,
        private readonly DefaultCustomerGroupsRepository $defaultCustomerGroupsRepository,
    ) {
    }

    public function getData(SearchCriteriaInterface $searchCriteria): GridData
    {
        $gridData = $this->customerGroupsDataFactory->getData($searchCriteria);
        $defaultGroupIds = $this->defaultCustomerGroupsRepository->getIdsUsedAsDefaultGroup();

        $records = [];
        foreach ($gridData->getRecords() as $record) {
            $record['unremovable'] = in_array((int) $record['id_group'], $defaultGroupIds, true);
            $records[] = $record;
        }

        return new GridData(
            new RecordCollection($records),
            $gridData->getRecordsTotal(),
            $gridData->getQuery()
        );
    }
}

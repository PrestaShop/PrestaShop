<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Grid\Data\Factory;

use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Data\GridDataInterface;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShopBundle\Entity\Enum\CustomerB2bStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CustomerB2bGridDataFactory implements GridDataFactoryInterface
{
    public function __construct(
        private readonly GridDataFactoryInterface $dataFactory,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getData(SearchCriteriaInterface $searchCriteria): GridDataInterface
    {
        $data = $this->dataFactory->getData($searchCriteria);
        $records = array_map([$this, 'modifyRecord'], $data->getRecords()->all());

        return new GridData(
            new RecordCollection($records),
            $data->getRecordsTotal(),
            $data->getQuery(),
        );
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return array<string, mixed>
     */
    private function modifyRecord(array $record): array
    {
        $record['status_label'] = CustomerB2bStatus::from($record['status'])->trans($this->translator);
        if ($record['has_multiple_roles']) {
            $record['role'] = $this->translator->trans('Multiple', [], 'Admin.Orderscustomers.Feature');
        }

        return $record;
    }
}

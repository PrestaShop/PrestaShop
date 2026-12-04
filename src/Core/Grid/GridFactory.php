<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Grid;

use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterValueSanitizer;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Search\Filters;
use PrestaShop\PrestaShop\Core\Search\Pagination;
use Symfony\Component\DependencyInjection\Container;

/**
 * Class GridFactory is responsible for creating final Grid instance.
 */
class GridFactory implements GridFactoryInterface
{
    /**
     * @param GridDefinitionFactoryInterface $definitionFactory
     * @param GridDataFactoryInterface $dataFactory
     * @param GridFilterFormFactoryInterface $filterFormFactory
     * @param HookDispatcherInterface $hookDispatcher
     */
    public function __construct(
        protected readonly GridDefinitionFactoryInterface $definitionFactory,
        protected readonly GridDataFactoryInterface $dataFactory,
        protected readonly GridFilterFormFactoryInterface $filterFormFactory,
        protected readonly HookDispatcherInterface $hookDispatcher
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function getGrid(SearchCriteriaInterface $searchCriteria): GridInterface
    {
        return $this->buildGrid($this->definitionFactory->getDefinition(), $searchCriteria);
    }

    protected function buildGrid(GridDefinitionInterface $definition, SearchCriteriaInterface $searchCriteria): GridInterface
    {
        // The filter form is built before fetching data so that its fields can validate the filter values first
        $filterForm = $this->filterFormFactory->create($definition);
        (new GridFilterValueSanitizer())->sanitizeSearchCriteria($filterForm, $searchCriteria);

        $data = $this->dataFactory->getData($searchCriteria);

        // Deleting the last rows of the displayed page leaves its offset past the end of the list
        if (Pagination::isOffsetOutOfRange($data->getRecordsTotal(), (int) $searchCriteria->getOffset())) {
            $searchCriteria = $this->withOffset(
                $searchCriteria,
                Pagination::computeValidOffset($data->getRecordsTotal(), (int) $searchCriteria->getLimit())
            );
            $data = $this->dataFactory->getData($searchCriteria);
        }

        $this->hookDispatcher->dispatchWithParameters('action' . Container::camelize($definition->getId()) . 'GridDataModifier', [
            'data' => &$data,
        ]);

        $filterForm->setData($searchCriteria->getFilters());

        return new Grid(
            $definition,
            $data,
            $searchCriteria,
            $filterForm
        );
    }

    private function withOffset(SearchCriteriaInterface $searchCriteria, int $offset): SearchCriteriaInterface
    {
        if ($searchCriteria instanceof Filters) {
            $searchCriteria = clone $searchCriteria;
            $searchCriteria->add(['offset' => $offset]);

            return $searchCriteria;
        }

        return new SearchCriteria(
            $searchCriteria->getFilters(),
            $searchCriteria->getOrderBy(),
            $searchCriteria->getOrderWay(),
            $offset,
            $searchCriteria->getLimit()
        );
    }
}

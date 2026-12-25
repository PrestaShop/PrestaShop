<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactory;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Search\Filters;
use Symfony\Component\Form\FormInterface;

class GridFactoryOffsetTest extends TestCase
{
    /**
     * @dataProvider provideSearchCriteria
     */
    public function testItShowsTheLastPopulatedPageWhenTheOffsetIsPastTheEnd(SearchCriteriaInterface $searchCriteria): void
    {
        $grid = $this->getGridFactory(range(1, 20))->getGrid($searchCriteria);

        self::assertSame(range(11, 20), $grid->getData()->getRecords()->all());
        self::assertSame(10, $grid->getSearchCriteria()->getOffset());
        self::assertSame(['id_customer' => 2], $grid->getSearchCriteria()->getFilters());
    }

    public static function provideSearchCriteria(): iterable
    {
        yield 'search criteria' => [new SearchCriteria(['id_customer' => 2], 'id', 'asc', 20, 10)];
        yield 'filters' => [new Filters([
            'filters' => ['id_customer' => 2], 'orderBy' => 'id', 'sortOrder' => 'asc', 'offset' => 20, 'limit' => 10,
        ])];
    }

    public function testItKeepsAnOffsetThatStillHoldsRecords(): void
    {
        $searchCriteria = new SearchCriteria([], 'id', 'asc', 20, 10);
        $grid = $this->getGridFactory(range(1, 21))->getGrid($searchCriteria);

        self::assertSame([21], $grid->getData()->getRecords()->all());
        self::assertSame($searchCriteria, $grid->getSearchCriteria());
    }

    /**
     * @param int[] $records
     */
    private function getGridFactory(array $records): GridFactory
    {
        $dataFactory = $this->createMock(GridDataFactoryInterface::class);
        $dataFactory->method('getData')->willReturnCallback(
            static fn (SearchCriteriaInterface $searchCriteria): GridData => new GridData(
                new RecordCollection(array_slice($records, (int) $searchCriteria->getOffset(), $searchCriteria->getLimit())),
                count($records)
            )
        );
        $definition = $this->createMock(GridDefinitionInterface::class);
        $definition->method('getId')->willReturn('test');
        $definitionFactory = $this->createMock(GridDefinitionFactoryInterface::class);
        $definitionFactory->method('getDefinition')->willReturn($definition);
        $filterFormFactory = $this->createMock(GridFilterFormFactoryInterface::class);
        $filterFormFactory->method('create')->willReturn($this->createMock(FormInterface::class));

        return new GridFactory(
            $definitionFactory,
            $dataFactory,
            $filterFormFactory,
            $this->createMock(HookDispatcherInterface::class)
        );
    }
}

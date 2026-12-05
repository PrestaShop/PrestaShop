<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\BulkActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\ViewOptionsCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinition;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactory;
use PrestaShop\PrestaShop\Core\Grid\GridFactory;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Search\Filters;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

class GridFactoryTest extends TestCase
{
    public function testArrayFilterValuesAreRemovedBeforeFetchingData(): void
    {
        $filters = new Filters([
            'filters' => [
                'name' => ['mug'],
                'active' => ['1'],
                'module_filter' => ['x'],
                'reference' => 'demo',
            ],
        ], 'product');

        $hookDispatcher = $this->createMock(HookDispatcherInterface::class);
        $hookDispatcher->method('dispatchWithParameters')->willReturnCallback(
            static function (string $hookName, array $parameters): void {
                if ('actionProductGridFilterFormModifier' === $hookName) {
                    /** @var FormBuilderInterface $formBuilder */
                    $formBuilder = $parameters['filter_form_builder'];
                    $formBuilder->add('module_filter', TextType::class);
                }
            }
        );

        $dataFactory = $this->createMock(GridDataFactoryInterface::class);
        $dataFactory
            ->expects($this->once())
            ->method('getData')
            ->with($this->callback(static fn (Filters $searchCriteria): bool => ['reference' => 'demo'] === $searchCriteria->getFilters()))
            ->willReturn(new GridData(new RecordCollection(), 0))
        ;

        $gridFactory = new GridFactory(
            $this->createDefinitionFactory(),
            $dataFactory,
            new GridFilterFormFactory(
                Forms::createFormFactoryBuilder()
                    ->addExtension(new ValidatorExtension(Validation::createValidator()))
                    ->getFormFactory(),
                $hookDispatcher
            ),
            $hookDispatcher
        );

        $grid = $gridFactory->getGrid($filters);

        $this->assertSame(['reference' => 'demo'], $filters->getFilters());
        $this->assertSame($filters, $grid->getSearchCriteria());
        $this->assertSame('demo', $grid->getFilterForm()->get('reference')->getData());
        $this->assertNull($grid->getFilterForm()->get('name')->getData());
    }

    public function testInvalidScalarFilterValuesAreRemovedBeforeFetchingData(): void
    {
        $filters = new Filters([
            'filters' => [
                'id_product' => 'abc',
                'carriers' => '1',
                'reference' => 'demo',
                'quantity' => '12',
            ],
        ], 'product');

        $hookDispatcher = $this->createMock(HookDispatcherInterface::class);
        $dataFactory = $this->createMock(GridDataFactoryInterface::class);
        $dataFactory
            ->expects($this->once())
            ->method('getData')
            ->with($this->callback(static fn (Filters $searchCriteria): bool => ['reference' => 'demo', 'quantity' => '12'] === $searchCriteria->getFilters()))
            ->willReturn(new GridData(new RecordCollection(), 0))
        ;

        $gridFactory = new GridFactory(
            $this->createDefinitionFactory(),
            $dataFactory,
            new GridFilterFormFactory(
                Forms::createFormFactoryBuilder()
                    ->addExtension(new ValidatorExtension(Validation::createValidator()))
                    ->getFormFactory(),
                $hookDispatcher
            ),
            $hookDispatcher
        );

        $grid = $gridFactory->getGrid($filters);

        $this->assertSame(['reference' => 'demo', 'quantity' => '12'], $filters->getFilters());
        $this->assertEquals(12, $grid->getFilterForm()->get('quantity')->getData());
        $this->assertNull($grid->getFilterForm()->get('id_product')->getData());
        $this->assertEmpty($grid->getFilterForm()->get('carriers')->getData());
    }

    private function createDefinitionFactory(): GridDefinitionFactoryInterface
    {
        $filters = (new FilterCollection())
            ->add(new Filter('name', TextType::class))
            ->add(new Filter('reference', TextType::class))
            ->add((new Filter('active', ChoiceType::class))->setTypeOptions([
                'choices' => ['Yes' => '1', 'No' => '0'],
            ]))
            ->add(new Filter('id_product', NumberType::class))
            ->add(new Filter('quantity', NumberType::class))
            ->add((new Filter('carriers', ChoiceType::class))->setTypeOptions([
                'choices' => ['A' => '1', 'B' => '2'],
                'multiple' => true,
            ]))
        ;

        $definitionFactory = $this->createMock(GridDefinitionFactoryInterface::class);
        $definitionFactory->method('getDefinition')->willReturn(new GridDefinition(
            'product',
            'Products',
            new ColumnCollection(),
            $filters,
            new GridActionCollection(),
            new BulkActionCollection(),
            new ViewOptionsCollection()
        ));

        return $definitionFactory;
    }
}

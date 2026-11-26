<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Filter;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\BulkActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\ViewOptionsCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinition;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactory;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterValueSanitizer;
use PrestaShop\PrestaShop\Core\Grid\Filter\HiddenFilter;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Search\Filters;
use PrestaShop\PrestaShop\Core\Util\ArabicToLatinDigitConverter;
use PrestaShopBundle\Form\Admin\Type\DatePickerType;
use PrestaShopBundle\Form\Admin\Type\DateRangeType;
use PrestaShopBundle\Form\Admin\Type\IntegerMinMaxFilterType;
use PrestaShopBundle\Form\Admin\Type\ReorderPositionsButtonType;
use PrestaShopBundle\Form\Admin\Type\YesAndNoChoiceType;
use PrestaShopBundle\Form\DataTransformer\ArabicToLatinDigitDataTransformer;
use PrestaShopBundle\Form\FormCloner;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class GridFilterValueSanitizerTest extends TestCase
{
    /**
     * @dataProvider getFilterValues
     */
    public function testSanitize(array $filterValues, array $expectedFilterValues): void
    {
        $sanitizedFilterValues = (new GridFilterValueSanitizer())->sanitize($this->createFilterForm(), $filterValues);

        $this->assertSame($expectedFilterValues, $sanitizedFilterValues);
    }

    public static function getFilterValues(): iterable
    {
        yield 'valid values are kept' => [
            [
                'id_category' => '3',
                'name' => 'mug',
                'active' => '1',
                'id_product' => ['min_field' => '1', 'max_field' => '10'],
                'date_add' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
                'carrier' => ['1', '2'],
                'shop' => ['1'],
                'position' => '2',
                'empty' => null,
            ],
            [
                'id_category' => '3',
                'name' => 'mug',
                'active' => '1',
                'id_product' => ['min_field' => '1', 'max_field' => '10'],
                'date_add' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
                'carrier' => ['1', '2'],
                'shop' => ['1'],
                'position' => '2',
                'empty' => null,
            ],
        ];

        yield 'array on a scalar field is removed' => [
            ['name' => ['mug'], 'id_category' => ['3'], 'reference' => 'demo'],
            ['reference' => 'demo'],
        ];

        yield 'array on a single choice field is removed' => [
            ['active' => ['1']],
            [],
        ];

        yield 'non scalar choice of a multiple choice field removes the value' => [
            ['carrier' => ['1', ['2']], 'shop' => [['1']]],
            [],
        ];

        yield 'invalid entries of a compound field are removed' => [
            [
                'id_product' => ['min_field' => ['1'], 'max_field' => '10', 'unknown' => '5'],
                'date_add' => ['from' => ['2026-01-01']],
            ],
            ['id_product' => ['max_field' => '10']],
        ];

        yield 'array on a compound field without data is removed' => [
            ['position' => ['2'], 'actions' => ['position' => '2']],
            [],
        ];

        yield 'field with a model transformer keeps its array' => [
            ['tags' => ['mug', 'cup']],
            ['tags' => ['mug', 'cup']],
        ];

        yield 'collection field keeps its entries' => [
            ['manufacturers' => ['5', '7']],
            ['manufacturers' => ['5', '7']],
        ];

        yield 'filter unknown to the form is left untouched' => [
            ['not_a_filter' => ['x']],
            ['not_a_filter' => ['x']],
        ];
    }

    public function testSanitizeSearchCriteriaUpdatesFilters(): void
    {
        $filters = new Filters(['limit' => 10, 'filters' => ['name' => ['mug'], 'reference' => 'demo']], 'product');

        (new GridFilterValueSanitizer())->sanitizeSearchCriteria($this->createFilterForm(), $filters);

        $this->assertSame(['reference' => 'demo'], $filters->getFilters());
        $this->assertSame(10, $filters->getLimit());
    }

    public function testSanitizeSearchCriteriaIgnoresOtherSearchCriteria(): void
    {
        $searchCriteria = new SearchCriteria(['name' => ['mug']]);

        (new GridFilterValueSanitizer())->sanitizeSearchCriteria($this->createFilterForm(), $searchCriteria);

        $this->assertSame(['name' => ['mug']], $searchCriteria->getFilters());
    }

    private function createFilterForm(): FormInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypes([
                new DatePickerType(new ArabicToLatinDigitDataTransformer(new ArabicToLatinDigitConverter())),
                new DateRangeType($translator, new FormCloner()),
                new IntegerMinMaxFilterType($translator),
                new ReorderPositionsButtonType($translator, []),
                new YesAndNoChoiceType($translator, []),
            ])
            ->getFormFactory();

        $filters = (new FilterCollection())
            ->add(new HiddenFilter('id_category'))
            ->add(new Filter('name', TextType::class))
            ->add(new Filter('reference', TextType::class))
            ->add(new Filter('active', YesAndNoChoiceType::class))
            ->add(new Filter('id_product', IntegerMinMaxFilterType::class))
            ->add(new Filter('date_add', DateRangeType::class))
            ->add((new Filter('carrier', ChoiceType::class))->setTypeOptions([
                'choices' => ['A' => '1', 'B' => '2'],
                'multiple' => true,
            ]))
            ->add((new Filter('shop', ChoiceType::class))->setTypeOptions([
                'choices' => ['A' => '1', 'B' => '2'],
                'multiple' => true,
                'expanded' => true,
            ]))
            ->add(new Filter('position', ReorderPositionsButtonType::class))
            ->add(new Filter('empty', TextType::class))
            ->add((new Filter('manufacturers', CollectionType::class))->setTypeOptions([
                'entry_type' => TextType::class,
                'allow_add' => true,
            ]))
        ;
        $definition = new GridDefinition(
            'product',
            'Products',
            new ColumnCollection(),
            $filters,
            new GridActionCollection(),
            new BulkActionCollection(),
            new ViewOptionsCollection()
        );

        // Modules add filters through this hook, the sanitizer must take them into account
        $hookDispatcher = $this->createMock(HookDispatcherInterface::class);
        $hookDispatcher->method('dispatchWithParameters')->willReturnCallback(
            static function (string $hookName, array $parameters): void {
                /** @var FormBuilderInterface $formBuilder */
                $formBuilder = $parameters['filter_form_builder'];
                $formBuilder->add('actions', ReorderPositionsButtonType::class);
                $formBuilder->add(
                    $formBuilder->create('tags', TextType::class)->addModelTransformer(new CallbackTransformer(
                        static fn (?array $tags): string => implode(',', $tags ?? []),
                        static fn (?string $tags): array => explode(',', (string) $tags)
                    ))
                );
            }
        );

        return (new GridFilterFormFactory($formFactory, $hookDispatcher))->create($definition);
    }
}

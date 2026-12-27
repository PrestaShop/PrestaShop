<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Filter;

use ArrayObject;
use PHPUnit\Framework\Attributes\DataProvider;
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
use PrestaShop\PrestaShop\Core\Localization\LocaleInterface;
use PrestaShop\PrestaShop\Core\Localization\Number\LocaleNumberTransformer;
use PrestaShop\PrestaShop\Core\Search\Filters;
use PrestaShop\PrestaShop\Core\Util\ArabicToLatinDigitConverter;
use PrestaShopBundle\Form\Admin\Type\DatePickerType;
use PrestaShopBundle\Form\Admin\Type\DateRangeType;
use PrestaShopBundle\Form\Admin\Type\IntegerMinMaxFilterType;
use PrestaShopBundle\Form\Admin\Type\NumberMinMaxFilterType;
use PrestaShopBundle\Form\Admin\Type\ReorderPositionsButtonType;
use PrestaShopBundle\Form\Admin\Type\SearchAndResetType;
use PrestaShopBundle\Form\Admin\Type\YesAndNoChoiceType;
use PrestaShopBundle\Form\DataTransformer\ArabicToLatinDigitDataTransformer;
use PrestaShopBundle\Form\Extension\NumberTypeExtension;
use PrestaShopBundle\Form\FormCloner;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class GridFilterValueSanitizerTest extends TestCase
{
    #[DataProvider('getFilterValues')]
    public function testSanitize(array $filterValues, array $expectedFilterValues): void
    {
        $filterForm = $this->createFilterForm();
        $sanitizedFilterValues = (new GridFilterValueSanitizer())->sanitize($filterForm, $filterValues);

        $this->assertSame($expectedFilterValues, $sanitizedFilterValues);
        // GridFactory then sets the sanitized values on the filter form, which must not fail
        $filterForm->setData($sanitizedFilterValues);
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
                'lang' => '2',
                'price' => ['min_field' => '1.5', 'max_field' => 20],
                'quantity' => '-3',
                'weight' => 1.5,
                'stock' => '',
                'brands' => '1,2',
                'actions' => 'x',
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
                'lang' => '2',
                'price' => ['min_field' => '1.5', 'max_field' => 20],
                'quantity' => '-3',
                'weight' => 1.5,
                'stock' => '',
                'brands' => '1,2',
                'actions' => 'x',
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
            ['position' => ['2'], 'reorder' => ['position' => '2']],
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
            ['not_a_filter' => ['x'], 'feature_id' => 'abc'],
            ['not_a_filter' => ['x'], 'feature_id' => 'abc'],
        ];

        yield 'scalar on a compound field is removed' => [
            ['id_product' => '5', 'date_add' => '2026-01-01', 'price' => '', 'reference' => 'demo'],
            ['reference' => 'demo'],
        ];

        // The product query builder reads it as a scalar, but setting it on the filter form always failed
        yield 'scalar on a position filter is removed' => [
            ['id_category' => '3', 'position' => '2'],
            ['id_category' => '3'],
        ];

        yield 'text on a number field is removed' => [
            ['quantity' => 'abc', 'weight' => '1,5', 'stock' => true, 'reference' => 'demo'],
            ['reference' => 'demo'],
        ];

        yield 'scalar on a multiple choice field is removed' => [
            ['carrier' => '1', 'shop' => '1', 'reference' => 'demo'],
            ['reference' => 'demo'],
        ];

        yield 'invalid scalar entries of a compound field are removed' => [
            [
                'id_product' => ['min_field' => 'abc', 'max_field' => '10'],
                'price' => ['min_field' => '1,5'],
            ],
            ['id_product' => ['max_field' => '10']],
        ];

        yield 'scalar not matching the data class of a field is removed' => [
            ['period' => 'x', 'reference' => 'demo'],
            ['reference' => 'demo'],
        ];

        // Symfony sets an empty data on a single choice field when the value is not a choice
        yield 'unknown choice of a single choice field is kept' => [
            ['active' => 'x'],
            ['active' => 'x'],
        ];

        yield 'field whose value does not reach its data keeps its scalar' => [
            ['unmapped_number' => 'abc'],
            ['unmapped_number' => 'abc'],
        ];

        yield 'compound field changing its data keeps its scalar entries' => [
            ['dimensions' => ['min_field' => '1,5', 'max_field' => '2']],
            ['dimensions' => ['min_field' => '1,5', 'max_field' => '2']],
        ];
    }

    #[DataProvider('getLocales')]
    public function testNumberValuesDoNotDependOnLocale(string $localeCode): void
    {
        $filterValues = ['quantity' => '1.5', 'weight' => '1,5', 'price' => ['min_field' => '-2', 'max_field' => '1e3']];

        $sanitizedFilterValues = (new GridFilterValueSanitizer())->sanitize($this->createFilterForm($localeCode), $filterValues);

        // The filter form data is a number, never a localized string: "1,5" cannot be set, in any locale
        $this->assertSame(['quantity' => '1.5', 'price' => ['min_field' => '-2', 'max_field' => '1e3']], $sanitizedFilterValues);
    }

    public static function getLocales(): iterable
    {
        yield 'english' => ['en-US'];
        yield 'french' => ['fr-FR'];
        yield 'arabic' => ['ar-SA'];
    }

    public function testScalarValuesAreKeptWhenTheFilterFormChangesItsData(): void
    {
        $filterForm = $this->createFilterForm('en-US', static function (FormBuilderInterface $formBuilder): void {
            $formBuilder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            });
        });
        $filterValues = ['quantity' => 'abc', 'id_product' => '5', 'carrier' => '1'];

        $this->assertSame($filterValues, (new GridFilterValueSanitizer())->sanitize($filterForm, $filterValues));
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

    /**
     * @param callable(FormBuilderInterface): void|null $modifyFilterForm
     */
    private function createFilterForm(string $localeCode = 'fr-FR', ?callable $modifyFilterForm = null): FormInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $locale = $this->createMock(LocaleInterface::class);
        $locale->method('getCode')->willReturn($localeCode);

        $formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new NumberTypeExtension(new LocaleNumberTransformer($locale)))
            ->addTypes([
                new DatePickerType(new ArabicToLatinDigitDataTransformer(new ArabicToLatinDigitConverter())),
                new DateRangeType($translator, new FormCloner()),
                new IntegerMinMaxFilterType($translator),
                new NumberMinMaxFilterType($translator),
                new ReorderPositionsButtonType($translator, []),
                new SearchAndResetType($this->createMock(UrlGeneratorInterface::class)),
                new YesAndNoChoiceType($translator, []),
            ])
            ->getFormFactory();

        $filters = (new FilterCollection())
            ->add(new HiddenFilter('id_category'))
            ->add(new Filter('name', TextType::class))
            ->add(new Filter('reference', TextType::class))
            ->add(new Filter('active', YesAndNoChoiceType::class))
            ->add(new Filter('id_product', IntegerMinMaxFilterType::class))
            ->add(new Filter('price', NumberMinMaxFilterType::class))
            ->add(new Filter('quantity', NumberType::class))
            ->add(new Filter('weight', NumberType::class))
            ->add((new Filter('stock', NumberType::class))->setTypeOptions(['html5' => true]))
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
            ->add((new Filter('lang', ChoiceType::class))->setTypeOptions([
                'choices' => ['A' => '1', 'B' => '2'],
                'expanded' => true,
            ]))
            ->add(new Filter('position', ReorderPositionsButtonType::class))
            ->add(new Filter('empty', TextType::class))
            ->add(new Filter('actions', SearchAndResetType::class))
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
            static function (string $hookName, array $parameters) use ($modifyFilterForm): void {
                /** @var FormBuilderInterface $formBuilder */
                $formBuilder = $parameters['filter_form_builder'];
                $formBuilder->add('reorder', ReorderPositionsButtonType::class);
                $formBuilder->add(
                    $formBuilder->create('tags', TextType::class)->addModelTransformer(new CallbackTransformer(
                        static fn (?array $tags): string => implode(',', $tags ?? []),
                        static fn (?string $tags): array => explode(',', (string) $tags)
                    ))
                );
                // A module field whose listener turns a comma separated list into choices
                $formBuilder->add(
                    $formBuilder->create('brands', ChoiceType::class, [
                        'choices' => ['A' => '1', 'B' => '2'],
                        'multiple' => true,
                    ])->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
                        if (is_string($event->getData())) {
                            $event->setData(explode(',', $event->getData()));
                        }
                    })
                );
                $formBuilder->add('unmapped_number', NumberType::class, ['mapped' => false]);
                // A module field holding an object, without children to map it to
                $formBuilder->add('period', FormType::class, ['data_class' => ArrayObject::class]);
                // A module compound field whose listener normalizes decimal commas before they reach its children
                $formBuilder->add(
                    $formBuilder->create('dimensions', IntegerMinMaxFilterType::class)
                        ->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
                            $event->setData(str_replace(',', '.', $event->getData() ?? []));
                        })
                );
                if (null !== $modifyFilterForm) {
                    $modifyFilterForm($formBuilder);
                }
            }
        );

        return (new GridFilterFormFactory($formFactory, $hookDispatcher))->create($definition);
    }
}

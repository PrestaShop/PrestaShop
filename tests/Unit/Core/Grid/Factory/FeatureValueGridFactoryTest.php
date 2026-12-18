<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Feature\Repository\FeatureRepository;
use PrestaShop\PrestaShop\Core\Grid\Action\Bulk\BulkActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\GridActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\ViewOptionsCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Data\GridData;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinition;
use PrestaShop\PrestaShop\Core\Grid\Factory\FeatureValueGridFactory;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShop\PrestaShop\Core\Grid\Filter\GridFilterFormFactory;
use PrestaShop\PrestaShop\Core\Grid\Record\RecordCollection;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\FeatureValueFilters;
use PrestaShopBundle\Form\Admin\Type\SearchAndResetType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class FeatureValueGridFactoryTest extends TestCase
{
    public function testArrayFilterValuesAreRemovedBeforeFetchingData(): void
    {
        $expectedFilters = ['feature_id' => 3, 'language_id' => 1, 'id_feature_value' => '5'];
        $filters = new FeatureValueFilters([
            'filters' => $expectedFilters + ['value' => ['blue']],
        ]);

        $dataFactory = $this->createMock(GridDataFactoryInterface::class);
        $dataFactory
            ->expects($this->once())
            ->method('getData')
            ->with($this->callback(static fn (FeatureValueFilters $searchCriteria): bool => $expectedFilters === $searchCriteria->getFilters()))
            ->willReturn(new GridData(new RecordCollection(), 0))
        ;

        $featureRepository = $this->createMock(FeatureRepository::class);
        $featureRepository->method('getFeatureName')->willReturn('Color');
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $hookDispatcher = $this->createMock(HookDispatcherInterface::class);

        $gridFactory = new FeatureValueGridFactory(
            $this->createDefinitionFactory(),
            $dataFactory,
            new GridFilterFormFactory(
                Forms::createFormFactoryBuilder()
                    ->addExtension(new ValidatorExtension(Validation::createValidator()))
                    ->addType(new SearchAndResetType($this->createMock(UrlGeneratorInterface::class)))
                    ->getFormFactory(),
                $hookDispatcher
            ),
            $hookDispatcher,
            $featureRepository,
            $translator
        );

        $grid = $gridFactory->getGrid($filters);

        $this->assertSame($expectedFilters, $filters->getFilters());
        $this->assertNull($grid->getFilterForm()->get('value')->getData());
    }

    private function createDefinitionFactory(): GridDefinitionFactoryInterface
    {
        $filters = (new FilterCollection())
            ->add(new Filter('id_feature_value', TextType::class))
            ->add(new Filter('value', TextType::class))
        ;

        $definitionFactory = $this->createMock(GridDefinitionFactoryInterface::class);
        $definitionFactory->method('getDefinition')->willReturn(new GridDefinition(
            'feature_value',
            'Feature values',
            new ColumnCollection(),
            $filters,
            new GridActionCollection(),
            new BulkActionCollection(),
            new ViewOptionsCollection()
        ));

        return $definitionFactory;
    }
}

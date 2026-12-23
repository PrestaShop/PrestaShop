<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Definition\Factory;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Employee\ContextEmployeeProviderInterface;
use PrestaShop\PrestaShop\Core\Feature\FeatureInterface;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\AccessibilityChecker\AccessibilityCheckerInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\ProductGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\Product\CatalogProductTypesCheckerInterface;
use PrestaShop\PrestaShop\Core\Security\AccessCheckerInterface;
use PrestaShop\PrestaShop\Core\Shop\ShopConstraintContextInterface;
use PrestaShopBundle\Form\Admin\Sell\Product\ProductTypeChoiceType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ProductGridDefinitionFactoryTest extends TestCase
{
    public function testProductTypeColumnFollowsCategoryAndDisplaysTheTypeLabel(): void
    {
        $columns = $this->getDefinition()->getColumns()->toArray();
        $columnIds = array_column($columns, 'id');

        $categoryPosition = array_search('category', $columnIds, true);
        $this->assertIsInt($categoryPosition);
        $this->assertSame('product_type', $columnIds[$categoryPosition + 1]);

        $productTypeColumn = $columns[$categoryPosition + 1];
        $this->assertSame('Type', $productTypeColumn['name']);
        $this->assertSame('product_type_label', $productTypeColumn['options']['field']);
        $this->assertFalse($productTypeColumn['options']['sortable']);
    }

    public function testProductTypeFilterUsesTheProductTypeChoiceType(): void
    {
        $filters = $this->getDefinition()->getFilters()->all();
        $this->assertArrayHasKey('product_type', $filters);

        $filter = $filters['product_type'];
        $this->assertSame(ProductTypeChoiceType::class, $filter->getType());
        $this->assertSame('product_type', $filter->getAssociatedColumn());
    }

    public function testProductTypeColumnAndFilterAreHiddenWhenTheCatalogHasASingleProductType(): void
    {
        $definition = $this->getDefinition(false);

        $this->assertNotContains('product_type', array_column($definition->getColumns()->toArray(), 'id'));
        $this->assertArrayNotHasKey('product_type', $definition->getFilters()->all());
    }

    public function testProductTypeColumnIsDisplayedWithoutChecker(): void
    {
        $factory = $this->createFactory();

        $this->assertContains('product_type', array_column($factory->getDefinition()->getColumns()->toArray(), 'id'));
    }

    private function getDefinition(bool $hasSeveralProductTypes = true): GridDefinitionInterface
    {
        $checker = $this->createMock(CatalogProductTypesCheckerInterface::class);
        $checker->method('hasSeveralProductTypes')->willReturn($hasSeveralProductTypes);

        return $this->createFactory($checker)->getDefinition();
    }

    private function createFactory(?CatalogProductTypesCheckerInterface $checker = null): ProductGridDefinitionFactory
    {
        $shopConstraintContext = $this->createMock(ShopConstraintContextInterface::class);
        $shopConstraintContext->method('getShopConstraint')->willReturn(ShopConstraint::shop(1));

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $contextEmployeeProvider = $this->createMock(ContextEmployeeProviderInterface::class);
        $contextEmployeeProvider->method('getProfileId')->willReturn(1);

        $factory = new ProductGridDefinitionFactory(
            $this->createMock(HookDispatcherInterface::class),
            $this->createMock(ConfigurationInterface::class),
            $this->createMock(FeatureInterface::class),
            $shopConstraintContext,
            $this->createMock(FormFactoryInterface::class),
            $this->createMock(AccessibilityCheckerInterface::class),
            $this->createMock(AccessibilityCheckerInterface::class),
            $this->createMock(AccessCheckerInterface::class),
            $contextEmployeeProvider,
            $checker
        );
        $factory->setTranslator($translator);

        return $factory;
    }
}

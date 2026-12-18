<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataProvider;

use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataProvider\CustomerGroupFormDataProvider;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

class CustomerGroupFormDataProviderTest extends TestCase
{
    public function testGetData(): void
    {
        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus
            ->expects($this->once())
            ->method('handle')
            ->with($this->callback(static function (GetCustomerGroupForEditing $query): bool {
                // The authorized modules are read on the shops of the context the employee has access to
                return 7 === $query->getCustomerGroupId()->getValue()
                    && ShopCollection::shops([1, 2]) == $query->getShopConstraint();
            }))
            ->willReturn(new EditableCustomerGroup(
                7,
                [1 => 'Wholesale', 2 => 'Grossiste'],
                new DecimalNumber('12.5'),
                true,
                false,
                [1, 2],
                [
                    new EditableCategoryReduction(4, new DecimalNumber('10')),
                    new EditableCategoryReduction(9, new DecimalNumber('20.25')),
                ],
                [3, 12],
            ))
        ;

        $this->assertSame([
            'name' => [1 => 'Wholesale', 2 => 'Grossiste'],
            'reduction' => 12.5,
            'price_display_method' => CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED,
            'show_prices' => false,
            'shop_association' => [1, 2],
            'category_reductions' => [
                ['category_id' => 4, 'reduction' => 10.0],
                ['category_id' => 9, 'reduction' => 20.25],
            ],
            'authorized_modules' => [3, 12],
        ], $this->buildDataProvider($queryBus)->getData(7));
    }

    public function testGetDataWithPricesTaxIncluded(): void
    {
        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus->method('handle')->willReturn(new EditableCustomerGroup(7, [1 => 'Wholesale'], new DecimalNumber('0'), false, true, [1], [], []));

        $data = $this->buildDataProvider($queryBus)->getData(7);

        $this->assertSame(CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED, $data['price_display_method']);
        $this->assertSame([], $data['category_reductions']);
        $this->assertSame([], $data['authorized_modules']);
    }

    public function testGetDataWithoutAnyGroupShopInTheContextHasNoModuleList(): void
    {
        $queryBus = $this->createMock(CommandBusInterface::class);
        // Shop 3 is in the context, but the employee has no access to it
        $queryBus->method('handle')->willReturn(new EditableCustomerGroup(7, [1 => 'Wholesale'], new DecimalNumber('0'), false, true, [3, 4], [], []));

        $this->assertNull($this->buildDataProvider($queryBus)->getData(7)['authorized_modules']);
    }

    public function testGetDefaultData(): void
    {
        $this->assertSame([
            'reduction' => 0,
            'price_display_method' => CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED,
            'show_prices' => true,
            'shop_association' => [1, 2, 3],
        ], $this->buildDataProvider($this->createMock(CommandBusInterface::class))->getDefaultData());
    }

    private function buildDataProvider(CommandBusInterface $queryBus): CustomerGroupFormDataProvider
    {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration
            ->method('get')
            ->with('PRICE_DISPLAY_METHOD')
            ->willReturn((string) CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED)
        ;

        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('getAssociatedShopIds')->willReturn([1, 2, 3]);

        $employeeContext = $this->createMock(EmployeeContext::class);
        $employeeContext->method('hasAuthorizationOnShop')->willReturnCallback(static fn (int $shopId): bool => 3 !== $shopId);

        return new CustomerGroupFormDataProvider($queryBus, $configuration, $shopContext, $employeeContext);
    }
}

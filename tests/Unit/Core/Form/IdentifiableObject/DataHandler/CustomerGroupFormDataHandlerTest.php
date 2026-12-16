<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler\CustomerGroupFormDataHandler;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

class CustomerGroupFormDataHandlerTest extends TestCase
{
    private const CONTEXT_SHOP_IDS = [1, 2];

    /**
     * @var object[]
     */
    private array $dispatchedCommands = [];

    public function testCreate(): void
    {
        $groupId = $this->buildDataHandler(new GroupId(42))->create([
            'name' => [1 => 'Wholesale', 2 => 'Grossiste'],
            'reduction' => 12.5,
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED,
            'show_prices' => false,
            'shop_association' => ['3'],
        ]);

        $this->assertSame(42, $groupId);
        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(AddCustomerGroupCommand::class, $command);
        $this->assertSame([1 => 'Wholesale', 2 => 'Grossiste'], $command->getLocalizedNames());
        $this->assertSame('12.5', (string) $command->getReductionPercent());
        $this->assertTrue($command->displayPriceTaxExcluded());
        $this->assertFalse($command->showPrice());
        $this->assertSame([3], $this->getShopIdValues($command->getShopIds()));
    }

    public function testCreateWithoutShopAssociationUsesTheContextShops(): void
    {
        $this->buildDataHandler(new GroupId(42))->create([
            'name' => [1 => 'Wholesale'],
            'reduction' => 0,
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
        ]);

        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(AddCustomerGroupCommand::class, $command);
        $this->assertFalse($command->displayPriceTaxExcluded());
        $this->assertSame(self::CONTEXT_SHOP_IDS, $this->getShopIdValues($command->getShopIds()));
    }

    public function testUpdate(): void
    {
        $this->buildDataHandler()->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
            'shop_association' => ['1', '2'],
            // Rows added and removed in the page leave holes in the collection keys
            'category_reductions' => [
                3 => ['category_id' => '4', 'reduction' => 10.5],
                5 => ['category_id' => '9', 'reduction' => '20'],
            ],
            'authorized_modules' => ['12', '7'],
        ]);

        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertSame(7, $command->getCustomerGroupId()->getValue());
        $this->assertSame([1 => 'Wholesale'], $command->getLocalizedNames());
        $this->assertSame('5', (string) $command->getReductionPercent());
        $this->assertFalse($command->displayPriceTaxExcluded());
        $this->assertTrue($command->showPrice());
        $this->assertSame([1, 2], $this->getShopIdValues($command->getShopIds()));
        $this->assertSame(
            [[4, '10.5'], [9, '20']],
            array_map(
                static fn (CategoryReduction $categoryReduction): array => [
                    $categoryReduction->getCategoryId()->getValue(),
                    (string) $categoryReduction->getReductionPercent(),
                ],
                $command->getCategoryReductions()
            )
        );
        $this->assertSame(
            [12, 7],
            array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds())
        );
        // The form displays the modules of the shops of the context
        $this->assertEquals(ShopCollection::shops(self::CONTEXT_SHOP_IDS), $command->getAuthorizedModulesShopConstraint());
    }

    public function testUpdateLeavesTheShopsTheEmployeeHasNoAccessToUnchanged(): void
    {
        $this->buildDataHandler(null, [1, 3])->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
            // The group has the shops 1, 2 and 3: the form does not display 2, and 3 was unticked
            'shop_association' => ['1'],
            'authorized_modules' => ['12'],
        ]);

        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertSame([1, 2], $this->getShopIdValues($command->getShopIds()));
        $this->assertEquals(ShopCollection::shops([1]), $command->getAuthorizedModulesShopConstraint());
    }

    public function testUpdateWithoutTheEditionFieldsKeepsThemUnchanged(): void
    {
        $this->buildDataHandler()->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
        ]);

        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertNull($command->getShopIds());
        $this->assertNull($command->getCategoryReductions());
        $this->assertNull($command->getAuthorizedModuleIds());
    }

    public function testUpdateWithAnEmptyListRemovesEveryCategoryReductionAndModule(): void
    {
        $this->buildDataHandler()->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
            'category_reductions' => [],
            'authorized_modules' => [],
        ]);

        $this->assertCount(1, $this->dispatchedCommands);
        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertSame([], $command->getCategoryReductions());
        $this->assertSame([], $command->getAuthorizedModuleIds());
    }

    /**
     * @param int[] $authorizedShopIds
     */
    private function buildDataHandler(?GroupId $createdGroupId = null, array $authorizedShopIds = [1, 2, 3]): CustomerGroupFormDataHandler
    {
        $commandBus = $this->createMock(CommandBusInterface::class);
        $commandBus
            ->method('handle')
            ->willReturnCallback(function (object $command) use ($createdGroupId): ?GroupId {
                $this->dispatchedCommands[] = $command;

                return $createdGroupId;
            })
        ;

        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('getAssociatedShopIds')->willReturn(self::CONTEXT_SHOP_IDS);

        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus->method('handle')->willReturn(
            new EditableCustomerGroup(7, [1 => 'Wholesale'], new DecimalNumber('0'), false, true, [1, 2, 3], [], [])
        );

        $employeeContext = $this->createMock(EmployeeContext::class);
        $employeeContext
            ->method('hasAuthorizationOnShop')
            ->willReturnCallback(static fn (int $shopId): bool => in_array($shopId, $authorizedShopIds, true))
        ;

        return new CustomerGroupFormDataHandler($commandBus, $queryBus, $shopContext, $employeeContext);
    }

    /**
     * @param ShopId[] $shopIds
     *
     * @return int[]
     */
    private function getShopIdValues(array $shopIds): array
    {
        return array_map(static fn (ShopId $shopId): int => $shopId->getValue(), $shopIds);
    }
}

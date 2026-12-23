<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\IdentifiableObject\DataHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\ValueObject\ModuleId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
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
        $this->assertFalse($command->showPrices());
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
        $this->assertTrue($command->showPrices());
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
        // The modules are edited for the shop of the context
        $this->assertSame(1, $command->getAuthorizedModulesShopId()->getValue());
        $this->assertSame(
            [12, 7],
            array_map(static fn (ModuleId $moduleId): int => $moduleId->getValue(), $command->getAuthorizedModuleIds())
        );
    }

    public function testUpdateOutsideOfASingleShopContextSetsNoModules(): void
    {
        $this->buildDataHandler(null, ShopConstraint::allShops())->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
            'authorized_modules' => ['12'],
        ]);

        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertNull($command->getAuthorizedModulesShopId());
        $this->assertNull($command->getAuthorizedModuleIds());
    }

    public function testUpdateSetsNoModulesForTheShopRemovedFromTheGroup(): void
    {
        $this->buildDataHandler()->update(7, [
            'name' => [1 => 'Wholesale'],
            'reduction' => '5',
            'price_display_method' => (string) CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => true,
            'shop_association' => ['2'],
            'authorized_modules' => ['12'],
        ]);

        $command = $this->dispatchedCommands[0];
        $this->assertInstanceOf(EditCustomerGroupCommand::class, $command);
        $this->assertSame([2], $this->getShopIdValues($command->getShopIds()));
        $this->assertNull($command->getAuthorizedModuleIds());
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

    private function buildDataHandler(?GroupId $createdGroupId = null, ?ShopConstraint $shopConstraint = null): CustomerGroupFormDataHandler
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
        $shopContext->method('getShopConstraint')->willReturn($shopConstraint ?? ShopConstraint::shop(1));
        $shopContext->method('getId')->willReturn(1);

        return new CustomerGroupFormDataHandler($commandBus, $shopContext);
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

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Customer\Group;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\Customer\Group\DefaultCustomerGroupsConfiguration;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Adapter\Shop\Context;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Feature\FeatureInterface;

class DefaultCustomerGroupsConfigurationTest extends TestCase
{
    private const SHOP_ID = 2;

    private Configuration&MockObject $configuration;
    private Context&MockObject $shopContext;
    private FeatureInterface&MockObject $multistoreFeature;
    private CustomerGroupValidator&MockObject $customerGroupValidator;

    protected function setUp(): void
    {
        $this->configuration = $this->getMockBuilder(Configuration::class)
            ->onlyMethods(['get', 'set', 'deleteFromContext'])
            ->disableOriginalConstructor()
            ->getMock();
        $this->shopContext = $this->getMockBuilder(Context::class)
            ->onlyMethods(['isAllShopContext', 'getShopConstraint'])
            ->getMock();
        $this->multistoreFeature = $this->createMock(FeatureInterface::class);
        $this->customerGroupValidator = $this->createMock(CustomerGroupValidator::class);
    }

    public function testGetConfigurationReadsTheContextShopValues(): void
    {
        $shopConstraint = $this->mockShopContext();
        $this->configuration
            ->method('get')
            ->willReturnMap([
                ['PS_UNIDENTIFIED_GROUP', null, $shopConstraint, '1'],
                ['PS_GUEST_GROUP', null, $shopConstraint, '2'],
                ['PS_CUSTOMER_GROUP', null, $shopConstraint, '5'],
            ]);

        $this->assertSame(
            ['visitors_group' => 1, 'guests_group' => 2, 'customers_group' => 5],
            $this->createConfiguration()->getConfiguration()
        );
    }

    public function testUpdateInAllShopsContextSetsEveryValue(): void
    {
        $this->mockShopContext(allShops: true);
        $this->customerGroupValidator
            ->expects($this->exactly(3))
            ->method('assertCanBeDefaultGroup')
            ->with($this->isInstanceOf(GroupId::class), ShopConstraint::allShops());

        $setValues = [];
        $this->configuration
            ->method('set')
            ->willReturnCallback(function (string $key, $value, ?ShopConstraint $shopConstraint) use (&$setValues): void {
                $this->assertNull($shopConstraint);
                $setValues[$key] = $value;
            });
        $this->configuration->expects($this->never())->method('deleteFromContext');

        $errors = $this->createConfiguration()->updateConfiguration([
            'visitors_group' => 1,
            'guests_group' => 2,
            'customers_group' => 5,
        ]);

        $this->assertSame([], $errors);
        $this->assertSame(['PS_UNIDENTIFIED_GROUP' => 1, 'PS_GUEST_GROUP' => 2, 'PS_CUSTOMER_GROUP' => 5], $setValues);
    }

    public function testUpdateInShopContextRemovesTheValuesWhoseOverrideIsUnchecked(): void
    {
        $shopConstraint = $this->mockShopContext();
        $this->customerGroupValidator
            ->expects($this->once())
            ->method('assertCanBeDefaultGroup')
            ->with(new GroupId(5), $shopConstraint);

        $this->configuration
            ->expects($this->once())
            ->method('set')
            ->with('PS_CUSTOMER_GROUP', 5, $shopConstraint);

        $deletedKeys = [];
        $this->configuration
            ->method('deleteFromContext')
            ->willReturnCallback(function (string $key, ShopConstraint $constraint) use (&$deletedKeys, $shopConstraint): void {
                $this->assertSame($shopConstraint, $constraint);
                $deletedKeys[] = $key;
            });

        $errors = $this->createConfiguration()->updateConfiguration([
            'visitors_group' => null,
            'guests_group' => null,
            'customers_group' => 5,
            'multistore_customers_group' => true,
        ]);

        $this->assertSame([], $errors);
        $this->assertSame(['PS_UNIDENTIFIED_GROUP', 'PS_GUEST_GROUP'], $deletedKeys);
    }

    public function testUpdateWithAGroupOfAnotherShopSavesNothing(): void
    {
        $this->mockShopContext();
        $this->customerGroupValidator
            ->method('assertCanBeDefaultGroup')
            ->willThrowException(new GroupConstraintException('', GroupConstraintException::GROUP_NOT_ASSOCIATED_TO_SHOP));
        $this->configuration->expects($this->never())->method('set');
        $this->configuration->expects($this->never())->method('deleteFromContext');

        $errors = $this->createConfiguration()->updateConfiguration([
            'visitors_group' => null,
            'guests_group' => null,
            'customers_group' => 5,
            'multistore_customers_group' => true,
        ]);

        $this->assertSame(
            [['key' => 'The selected group is not associated to the current store.', 'parameters' => [], 'domain' => 'Admin.Shopparameters.Notification']],
            $errors
        );
    }

    private function mockShopContext(bool $allShops = false): ShopConstraint
    {
        $shopConstraint = $allShops ? ShopConstraint::allShops() : ShopConstraint::shop(self::SHOP_ID);
        $this->shopContext->method('isAllShopContext')->willReturn($allShops);
        $this->shopContext->method('getShopConstraint')->willReturn($shopConstraint);
        $this->multistoreFeature->method('isUsed')->willReturn(true);

        return $shopConstraint;
    }

    private function createConfiguration(): DefaultCustomerGroupsConfiguration
    {
        return new DefaultCustomerGroupsConfiguration(
            $this->configuration,
            $this->shopContext,
            $this->multistoreFeature,
            $this->customerGroupValidator
        );
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Customer\Group\CommandHandler;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\Employee;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\Resetter\CustomerGroupResetter;
use Tests\Resources\Resetter\ShopResetter;

class CustomerGroupEmployeeShopAccessTest extends KernelTestCase
{
    private const DEFAULT_LANGUAGE_ID = 1;
    private const DEFAULT_SHOP_ID = 1;
    private const DEFAULT_SHOP_GROUP_ID = 1;
    private const DEFAULT_CATEGORY_ID = 2;
    private const SUPER_ADMIN_PROFILE_ID = 1;
    private const RESTRICTED_PROFILE_ID = 2;

    private static int $secondShopId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        CustomerGroupResetter::resetCustomerGroups();

        $secondShop = new Shop();
        $secondShop->name = 'Customer group employee access shop';
        $secondShop->id_shop_group = self::DEFAULT_SHOP_GROUP_ID;
        $secondShop->id_category = self::DEFAULT_CATEGORY_ID;
        $secondShop->save();
        self::$secondShopId = (int) $secondShop->id;
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        CustomerGroupResetter::resetCustomerGroups();
        ShopResetter::resetShops();
    }

    public function testTheShopsHiddenFromTheEmployeeKeepTheirAssociation(): void
    {
        $groupId = $this->addGroup([self::DEFAULT_SHOP_ID, self::$secondShopId]);

        $this->setEmployeeShops(self::RESTRICTED_PROFILE_ID, [self::DEFAULT_SHOP_ID]);
        $this->getCommandBus()->handle((new EditCustomerGroupCommand($groupId))->setShopIds([self::DEFAULT_SHOP_ID]));

        $this->assertEqualsCanonicalizing([self::DEFAULT_SHOP_ID, self::$secondShopId], $this->getGroupRepository()->getAssociatedShopIds($groupId));
    }

    public function testTheEmployeeCannotAddAShopTheyHaveNoAccessTo(): void
    {
        $groupId = $this->addGroup([self::DEFAULT_SHOP_ID]);

        $this->setEmployeeShops(self::RESTRICTED_PROFILE_ID, [self::DEFAULT_SHOP_ID]);
        $this->assertUnauthorizedShop(fn () => $this->getCommandBus()->handle(
            (new EditCustomerGroupCommand($groupId))->setShopIds([self::DEFAULT_SHOP_ID, self::$secondShopId])
        ));
        $this->assertUnauthorizedShop(fn () => $this->addGroup([self::$secondShopId]));

        $this->assertSame([self::DEFAULT_SHOP_ID], $this->getGroupRepository()->getAssociatedShopIds($groupId));
    }

    public function testASuperAdminCanRemoveEveryShop(): void
    {
        $groupId = $this->addGroup([self::DEFAULT_SHOP_ID, self::$secondShopId]);

        $this->setEmployeeShops(self::SUPER_ADMIN_PROFILE_ID, [self::DEFAULT_SHOP_ID]);
        $this->getCommandBus()->handle((new EditCustomerGroupCommand($groupId))->setShopIds([self::DEFAULT_SHOP_ID]));

        $this->assertSame([self::DEFAULT_SHOP_ID], $this->getGroupRepository()->getAssociatedShopIds($groupId));
    }

    public function testWithoutEmployeeTheShopListIsTheFinalState(): void
    {
        $groupId = $this->addGroup([self::DEFAULT_SHOP_ID, self::$secondShopId]);

        $this->getCommandBus()->handle((new EditCustomerGroupCommand($groupId))->setShopIds([self::$secondShopId]));

        $this->assertSame([self::$secondShopId], $this->getGroupRepository()->getAssociatedShopIds($groupId));
    }

    private function assertUnauthorizedShop(callable $dispatch): void
    {
        try {
            $dispatch();
            $this->fail('The shop the employee has no access to was accepted');
        } catch (GroupConstraintException $e) {
            $this->assertSame(GroupConstraintException::UNAUTHORIZED_SHOP, $e->getCode());
        }
    }

    /**
     * @param int[] $shopIds
     */
    private function addGroup(array $shopIds): int
    {
        /** @var GroupId $groupId */
        $groupId = $this->getCommandBus()->handle(new AddCustomerGroupCommand(
            [self::DEFAULT_LANGUAGE_ID => 'Employee access group'],
            new DecimalNumber('0'),
            false,
            true,
            $shopIds
        ));

        return $groupId->getValue();
    }

    /**
     * @param int[] $shopIds
     */
    private function setEmployeeShops(int $profileId, array $shopIds): void
    {
        // The context can only be replaced before it is used
        self::ensureKernelShutdown();
        self::bootKernel();
        self::getContainer()->set(EmployeeContext::class, new EmployeeContext(
            new Employee(1, $profileId, self::DEFAULT_LANGUAGE_ID, 'John', 'Doe', 'john@example.com', '', '', 0, self::DEFAULT_SHOP_ID, $shopIds, []),
            [self::DEFAULT_SHOP_ID, self::$secondShopId]
        ));
    }

    private function getCommandBus(): CommandBusInterface
    {
        return self::getContainer()->get('prestashop.core.command_bus');
    }

    private function getGroupRepository(): GroupRepository
    {
        return self::getContainer()->get(GroupRepository::class);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Customer;
use Doctrine\DBAL\ArrayParameterType;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerGroupsQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\Resetter\CustomerGroupResetter;
use Tests\Resources\Resetter\ShopResetter;

class CustomerGroupsQueryBuilderTest extends KernelTestCase
{
    private const LANGUAGE_ID = 1;
    private const SHOP_ID = 1;
    private const SHOP_GROUP_ID = 1;
    private const CATEGORY_ID = 2;
    private const CUSTOMERS_GROUP_ID = 3;
    private const TEN_MEMBERS = 10;
    private const CREATION_DATE = '2001-02-03';

    private static int $fivePercentGroupId;
    private static int $fifteenPercentGroupId;
    private static int $halfPercentGroupId;
    private static int $secondShopId;
    private static int $secondShopOnlyGroupId;

    private CustomerGroupsQueryBuilder $queryBuilder;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        CustomerGroupResetter::resetCustomerGroups();

        self::bootKernel();
        $secondShop = new Shop();
        $secondShop->name = 'Customer groups query builder second shop';
        $secondShop->id_shop_group = self::SHOP_GROUP_ID;
        $secondShop->id_category = self::CATEGORY_ID;
        $secondShop->add();
        self::$secondShopId = (int) $secondShop->id;

        /** @var CommandBusInterface $commandBus */
        $commandBus = self::getContainer()->get('prestashop.core.command_bus');
        self::$fivePercentGroupId = self::addGroup($commandBus, 'Five percent', '5', true);
        self::$fifteenPercentGroupId = self::addGroup($commandBus, 'Fifteen percent', '15', false);
        self::$halfPercentGroupId = self::addGroup($commandBus, 'Half percent', '0.5', true);
        self::$secondShopOnlyGroupId = self::addGroup($commandBus, 'Second shop only', '0', true, [self::$secondShopId]);

        // Ten members in the first shop, one in the second shop and a deleted one, which is never counted
        for ($i = 0; $i < self::TEN_MEMBERS; ++$i) {
            self::addMember(self::$fifteenPercentGroupId, $i, self::SHOP_ID);
        }
        self::addMember(self::$fifteenPercentGroupId, self::TEN_MEMBERS, self::$secondShopId);
        self::addMember(self::$fifteenPercentGroupId, self::TEN_MEMBERS + 1, self::SHOP_ID, true);

        // The default groups can be created the same day (a test database built just before the run): a fixed date
        // tells the groups of the test apart
        self::getContainer()->get('doctrine.dbal.default_connection')->createQueryBuilder()
            ->update(self::getContainer()->getParameter('database_prefix') . 'group')
            ->set('date_add', ':dateAdd')
            ->where('id_group IN (:groupIds)')
            ->setParameter('dateAdd', self::CREATION_DATE . ' 10:00:00')
            ->setParameter('groupIds', [self::$fivePercentGroupId, self::$fifteenPercentGroupId, self::$halfPercentGroupId], ArrayParameterType::INTEGER)
            ->executeStatement();
        self::ensureKernelShutdown();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        CustomerGroupResetter::resetCustomerGroups();
        ShopResetter::resetShops();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->queryBuilder = $this->createQueryBuilder(null);
    }

    /**
     * @param array<string, mixed> $filters
     * @param string[] $expectedGroups
     */
    #[DataProvider('provideFilters')]
    public function testFilters(array $filters, array $expectedGroups): void
    {
        $searchCriteria = new SearchCriteria($filters, 'id_group', 'asc', 0, 50);

        $groupIds = array_map(
            'intval',
            $this->queryBuilder->getSearchQueryBuilder($searchCriteria)->executeQuery()->fetchFirstColumn()
        );
        $count = (int) $this->queryBuilder->getCountQueryBuilder($searchCriteria)->executeQuery()->fetchOne();

        $expectedGroupIds = $this->resolveGroupIds($expectedGroups);
        $this->assertSame($expectedGroupIds, $groupIds);
        $this->assertSame(count($expectedGroupIds), $count);
    }

    public static function provideFilters(): iterable
    {
        yield 'id is an exact match' => [['id_group' => 1], ['visitors']];
        yield 'name is a partial match' => [['name' => 'percen'], ['five', 'fifteen', 'half']];
        yield 'reduction is a partial match' => [['reduction' => 5], ['five', 'fifteen', 'half']];
        yield 'reduction still narrows down' => [['reduction' => 15], ['fifteen']];
        yield 'members is a partial match' => [['members' => 1], ['customers', 'fifteen']];
        yield 'show prices' => [['show_prices' => 0], ['fifteen']];
        yield 'creation date range' => [['date_add' => ['from' => self::CREATION_DATE, 'to' => self::CREATION_DATE]], ['five', 'fifteen', 'half']];
    }

    public function testMembersAreCounted(): void
    {
        $membersByGroupId = $this->getMembersByGroupId($this->queryBuilder);

        // The members of every shop, without the deleted one
        $this->assertSame(self::TEN_MEMBERS + 1, $membersByGroupId[self::$fifteenPercentGroupId]);
        $this->assertSame(1, $membersByGroupId[self::CUSTOMERS_GROUP_ID]);
        $this->assertSame(0, $membersByGroupId[self::$fivePercentGroupId]);
    }

    public function testShopContextListsTheGroupsOfTheShop(): void
    {
        $firstShopGroupIds = array_keys($this->getMembersByGroupId($this->createQueryBuilder(self::SHOP_ID)));
        $this->assertContains(self::$fivePercentGroupId, $firstShopGroupIds);
        $this->assertNotContains(self::$secondShopOnlyGroupId, $firstShopGroupIds);

        $secondShopGroupIds = array_keys($this->getMembersByGroupId($this->createQueryBuilder(self::$secondShopId)));
        $this->assertContains(self::$secondShopOnlyGroupId, $secondShopGroupIds);
        $this->assertNotContains(self::$fivePercentGroupId, $secondShopGroupIds);
    }

    public function testShopContextCountsTheMembersOfTheShop(): void
    {
        $membersByGroupId = $this->getMembersByGroupId($this->createQueryBuilder(self::SHOP_ID));
        $this->assertSame(self::TEN_MEMBERS, $membersByGroupId[self::$fifteenPercentGroupId]);

        // When the shop group shares its customers, the members of every shop of the group are counted
        $membersByGroupId = $this->getMembersByGroupId($this->createQueryBuilder(self::SHOP_ID, true));
        $this->assertSame(self::TEN_MEMBERS + 1, $membersByGroupId[self::$fifteenPercentGroupId]);
    }

    /**
     * @param int|null $shopId null for the all shops context
     */
    private function createQueryBuilder(?int $shopId, bool $groupSharesCustomers = false): CustomerGroupsQueryBuilder
    {
        $languageContext = $this->createMock(LanguageContext::class);
        $languageContext->method('getId')->willReturn(self::LANGUAGE_ID);
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isAllShopContext')->willReturn(null === $shopId);
        $shopContext->method('getAssociatedShopIds')->willReturn(null === $shopId ? [] : [$shopId]);
        $shopContext->method('getShopGroupId')->willReturn(self::SHOP_GROUP_ID);
        $shopContext->method('hasGroupSharingCustomers')->willReturn($groupSharesCustomers);

        return new CustomerGroupsQueryBuilder(
            self::getContainer()->get('doctrine.dbal.default_connection'),
            self::getContainer()->getParameter('database_prefix'),
            new DoctrineSearchCriteriaApplicator(),
            $languageContext,
            $shopContext
        );
    }

    /**
     * @return array<int, int> members count indexed by group id
     */
    private function getMembersByGroupId(CustomerGroupsQueryBuilder $queryBuilder): array
    {
        $rows = $queryBuilder->getSearchQueryBuilder(new SearchCriteria([], 'id_group', 'asc', 0, 50))->executeQuery()->fetchAllAssociative();

        return array_map('intval', array_column($rows, 'members', 'id_group'));
    }

    /**
     * @param string[] $groups
     *
     * @return int[]
     */
    private function resolveGroupIds(array $groups): array
    {
        $groupIds = [
            'visitors' => 1,
            'customers' => self::CUSTOMERS_GROUP_ID,
            'five' => self::$fivePercentGroupId,
            'fifteen' => self::$fifteenPercentGroupId,
            'half' => self::$halfPercentGroupId,
        ];
        $resolved = array_map(static fn (string $group): int => $groupIds[$group], $groups);
        sort($resolved);

        return $resolved;
    }

    /**
     * @param int[] $shopIds
     */
    private static function addGroup(CommandBusInterface $commandBus, string $name, string $reduction, bool $showPrices, array $shopIds = [self::SHOP_ID]): int
    {
        /** @var GroupId $groupId */
        $groupId = $commandBus->handle(new AddCustomerGroupCommand(
            [self::LANGUAGE_ID => $name],
            new DecimalNumber($reduction),
            false,
            $showPrices,
            $shopIds
        ));

        return $groupId->getValue();
    }

    private static function addMember(int $groupId, int $index, int $shopId, bool $deleted = false): void
    {
        $customer = new Customer();
        $customer->id_shop = $shopId;
        $customer->id_shop_group = self::SHOP_GROUP_ID;
        $customer->deleted = $deleted;
        $customer->firstname = 'Member';
        $customer->lastname = 'Member ' . chr(ord('A') + $index);
        $customer->email = sprintf('member%d@customer-groups-query-builder.test', $index);
        $customer->passwd = password_hash('CustomerGroupsQueryBuilder', PASSWORD_BCRYPT);
        $customer->id_default_group = $groupId;
        $customer->add();
        $customer->updateGroup([$groupId]);
    }
}

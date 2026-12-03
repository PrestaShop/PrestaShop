<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Customer;
use Doctrine\DBAL\ArrayParameterType;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerGroupsQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\Resetter\CustomerGroupResetter;

class CustomerGroupsQueryBuilderTest extends KernelTestCase
{
    private const LANGUAGE_ID = 1;
    private const SHOP_ID = 1;
    private const CUSTOMERS_GROUP_ID = 3;
    private const TEN_MEMBERS = 10;
    private const CREATION_DATE = '2001-02-03';

    private static int $fivePercentGroupId;
    private static int $fifteenPercentGroupId;
    private static int $halfPercentGroupId;

    private CustomerGroupsQueryBuilder $queryBuilder;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CustomerGroupResetter::resetCustomerGroups();

        self::bootKernel();
        /** @var CommandBusInterface $commandBus */
        $commandBus = self::getContainer()->get('prestashop.core.command_bus');
        self::$fivePercentGroupId = self::addGroup($commandBus, 'Five percent', '5', true);
        self::$fifteenPercentGroupId = self::addGroup($commandBus, 'Fifteen percent', '15', false);
        self::$halfPercentGroupId = self::addGroup($commandBus, 'Half percent', '0.5', true);

        for ($i = 0; $i < self::TEN_MEMBERS; ++$i) {
            self::addMember(self::$fifteenPercentGroupId, $i);
        }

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
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $languageContext = $this->createMock(LanguageContext::class);
        $languageContext->method('getId')->willReturn(self::LANGUAGE_ID);
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isAllShopContext')->willReturn(true);

        $this->queryBuilder = new CustomerGroupsQueryBuilder(
            self::getContainer()->get('doctrine.dbal.default_connection'),
            self::getContainer()->getParameter('database_prefix'),
            new DoctrineSearchCriteriaApplicator(),
            $languageContext,
            $shopContext
        );
    }

    /**
     * @dataProvider provideFilters
     *
     * @param array<string, mixed> $filters
     * @param string[] $expectedGroups
     */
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
        $rows = $this->queryBuilder->getSearchQueryBuilder(new SearchCriteria([], 'id_group', 'asc', 0, 50))->executeQuery()->fetchAllAssociative();
        $membersByGroupId = array_column($rows, 'members', 'id_group');

        $this->assertSame(self::TEN_MEMBERS, (int) $membersByGroupId[self::$fifteenPercentGroupId]);
        $this->assertSame(1, (int) $membersByGroupId[self::CUSTOMERS_GROUP_ID]);
        $this->assertSame(0, (int) $membersByGroupId[self::$fivePercentGroupId]);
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

    private static function addGroup(CommandBusInterface $commandBus, string $name, string $reduction, bool $showPrice): int
    {
        /** @var GroupId $groupId */
        $groupId = $commandBus->handle(new AddCustomerGroupCommand(
            [self::LANGUAGE_ID => $name],
            new DecimalNumber($reduction),
            false,
            $showPrice,
            [self::SHOP_ID]
        ));

        return $groupId->getValue();
    }

    private static function addMember(int $groupId, int $index): void
    {
        $customer = new Customer();
        $customer->firstname = 'Member';
        $customer->lastname = 'Member ' . chr(ord('A') + $index);
        $customer->email = sprintf('member%d@customer-groups-query-builder.test', $index);
        $customer->passwd = password_hash('CustomerGroupsQueryBuilder', PASSWORD_BCRYPT);
        $customer->id_default_group = $groupId;
        $customer->add();
        $customer->updateGroup([$groupId]);
    }
}

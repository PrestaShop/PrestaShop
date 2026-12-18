<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Core\Grid\Query;

use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Context\LanguageContextBuilder;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\B2bRole\DefaultRole;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Grid\Query\CustomerB2bQueryBuilder;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineSearchCriteriaApplicator;
use PrestaShop\PrestaShop\Core\Grid\Query\Filter\DoctrineFilterApplicator;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteria;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;
use PrestaShopBundle\Entity\Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CustomerB2bQueryBuilderTest extends KernelTestCase
{
    private const CONTEXT_LANG_ID = 1;
    private const DEFAULT_SHOP_ID = 1;
    private const DEFAULT_SHOP_GROUP_ID = 1;
    /** Every customer of this test has an email ending with it, so the rows of other fixtures are filtered out. */
    private const EMAIL_MARKER = '@customer-b2b-grid.test';

    private Connection $connection;
    private string $dbPrefix;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->connection = self::getContainer()->get('database_connection');
        $this->dbPrefix = self::getContainer()->getParameter('database_prefix');
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();

        parent::tearDown();
    }

    public function testDistinctRolesAreFlaggedAsMultipleRoles(): void
    {
        $adminRoleId = $this->getRoleId(DefaultRole::ADMIN);
        $buyerRoleId = $this->getRoleId(DefaultRole::BUYER);

        $mixed = $this->insertCustomer('mixed');
        $this->linkToBusinessEntity($mixed, $this->insertBusinessEntity('Mixed Default Corp'), $adminRoleId, isDefault: true);
        $this->linkToBusinessEntity($mixed, $this->insertBusinessEntity('Mixed Other Corp'), $buyerRoleId);

        $sameRole = $this->insertCustomer('same-role');
        $this->linkToBusinessEntity($sameRole, $this->insertBusinessEntity('Same Default Corp'), $buyerRoleId, isDefault: true);
        $this->linkToBusinessEntity($sameRole, $this->insertBusinessEntity('Same Other Corp'), $buyerRoleId);

        $rows = $this->fetchRowsById($this->createSingleShopQueryBuilder());

        $this->assertCount(2, $rows, 'The grid should list one row per B2B customer, however many links they have.');
        $this->assertTrue((bool) $rows[$mixed]['has_multiple_roles'], 'Two different roles should set the multiple roles flag.');
        $this->assertFalse((bool) $rows[$sameRole]['has_multiple_roles'], 'The same role in several business entities should not set the multiple roles flag.');
        $this->assertSame($this->getRoleName($buyerRoleId), $rows[$sameRole]['role'], 'A customer with a single role should show that role.');
        $this->assertSame('Same Default Corp', $rows[$sameRole]['company'], 'The company should be the default business entity.');
    }

    public function testDefaultBusinessEntityIsShownWhenItMatchesFilters(): void
    {
        $roleId = $this->getRoleId(DefaultRole::BUYER);
        $customer = $this->insertCustomer('customer');
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Other Corp'), $roleId);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Default Corp'), $roleId, isDefault: true);

        $filters = ['company' => 'Corp'];
        $queryBuilder = $this->createSingleShopQueryBuilder();
        $rows = $this->fetchRowsById($queryBuilder, $filters);

        $this->assertSame('Default Corp', $rows[$customer]['company']);
        $this->assertSame(1, $this->countRows($queryBuilder, $filters), 'The count should not depend on the number of matching links.');
    }

    public function testFirstMatchingBusinessEntityIsShownWhenFiltersExcludeDefaultOne(): void
    {
        $adminRoleId = $this->getRoleId(DefaultRole::ADMIN);
        $buyerRoleId = $this->getRoleId(DefaultRole::BUYER);
        $customer = $this->insertCustomer('customer');
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Default Corp'), $buyerRoleId, isDefault: true);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('First Corp'), $adminRoleId);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Second Corp'), $adminRoleId);
        $this->insertCustomer('without-company');

        $queryBuilder = $this->createSingleShopQueryBuilder();
        $filteredByRole = $this->fetchRowsById($queryBuilder, ['role' => $adminRoleId]);
        $filteredByCompany = $this->fetchRowsById($queryBuilder, ['company' => 'Second']);

        $this->assertSame([$customer], array_keys($filteredByRole));
        $this->assertSame('First Corp', $filteredByRole[$customer]['company']);
        $this->assertSame($this->getRoleName($adminRoleId), $filteredByRole[$customer]['role'], 'The role should come from the matching business entities.');
        $this->assertFalse((bool) $filteredByRole[$customer]['has_multiple_roles'], 'Roles excluded by the filters should not count towards multiple roles.');
        $this->assertSame([$customer], array_keys($filteredByCompany));
        $this->assertSame('Second Corp', $filteredByCompany[$customer]['company']);
    }

    public function testRoleAndCompanyFiltersApplyToSameLink(): void
    {
        $adminRoleId = $this->getRoleId(DefaultRole::ADMIN);
        $buyerRoleId = $this->getRoleId(DefaultRole::BUYER);
        $companyId = $this->insertBusinessEntity('Target Corp');

        $adminOfCompany = $this->insertCustomer('admin-of-company');
        $this->linkToBusinessEntity($adminOfCompany, $companyId, $adminRoleId, isDefault: true);

        $adminElsewhere = $this->insertCustomer('admin-elsewhere');
        $this->linkToBusinessEntity($adminElsewhere, $companyId, $buyerRoleId, isDefault: true);
        $this->linkToBusinessEntity($adminElsewhere, $this->insertBusinessEntity('Elsewhere Corp'), $adminRoleId);

        $filters = ['company' => 'Target', 'role' => $adminRoleId];
        $queryBuilder = $this->createSingleShopQueryBuilder();

        $this->assertSame([$adminOfCompany], $this->fetchCustomerIds($queryBuilder, $filters));
        $this->assertSame(1, $this->countRows($queryBuilder, $filters), 'The count should not include a customer who holds the role in another company.');
    }

    public function testSoftDeletedBusinessEntityIsIgnored(): void
    {
        $adminRoleId = $this->getRoleId(DefaultRole::ADMIN);
        $buyerRoleId = $this->getRoleId(DefaultRole::BUYER);
        $deletedEntity = $this->insertBusinessEntity('Deleted Corp', deleted: true);

        $withOtherCompany = $this->insertCustomer('deleted-default');
        $this->linkToBusinessEntity($withOtherCompany, $deletedEntity, $adminRoleId, isDefault: true);
        $this->linkToBusinessEntity($withOtherCompany, $this->insertBusinessEntity('Still Here Corp'), $buyerRoleId);

        $withoutCompany = $this->insertCustomer('deleted-only');
        $this->linkToBusinessEntity($withoutCompany, $deletedEntity, $adminRoleId, isDefault: true);

        $queryBuilder = $this->createSingleShopQueryBuilder();
        $rows = $this->fetchRowsById($queryBuilder);

        $this->assertSame([$withOtherCompany, $withoutCompany], array_keys($rows), 'Customers of a deleted business entity should still be listed.');
        $this->assertSame('Still Here Corp', $rows[$withOtherCompany]['company'], 'The remaining business entity should replace the deleted default one.');
        $this->assertSame($this->getRoleName($buyerRoleId), $rows[$withOtherCompany]['role'], 'The role should come from the remaining business entity.');
        $this->assertFalse((bool) $rows[$withOtherCompany]['has_multiple_roles'], 'A role held in a deleted business entity should not count towards multiple roles.');
        $this->assertNull($rows[$withoutCompany]['company'], 'A deleted business entity should not be shown as the company.');
        $this->assertNull($rows[$withoutCompany]['role'], 'A role held in a deleted business entity should not be shown.');
        $this->assertSame([], $this->fetchCustomerIds($queryBuilder, ['role' => $adminRoleId]), 'The role filter should ignore a deleted business entity.');
        $this->assertSame([], $this->fetchCustomerIds($queryBuilder, ['company' => 'Deleted Corp']), 'The company filter should ignore a deleted business entity.');
    }

    public function testDeletedCustomerIsNotListed(): void
    {
        $listed = $this->insertCustomer('still-customer');
        $deleted = $this->insertCustomer('deleted-customer', deleted: true);

        $queryBuilder = $this->createSingleShopQueryBuilder();
        $rows = $this->fetchRowsById($queryBuilder);

        $this->assertArrayHasKey($listed, $rows, 'A customer who is not deleted should be listed.');
        $this->assertArrayNotHasKey($deleted, $rows, 'A B2B profile whose customer is deleted should not be listed.');
        $this->assertSame(1, $this->countRows($queryBuilder), 'The count should not include deleted customers.');
    }

    public function testShopComesFromBusinessEntity(): void
    {
        $roleId = $this->getRoleId(DefaultRole::BUYER);
        $groupId = $this->insertShopGroup();
        $customerShopId = $this->insertShop($groupId, 'Customer shop');
        $entityShopId = $this->insertShop($groupId, 'Entity shop', active: false);
        $outsideShopId = $this->insertShop($this->insertShopGroup(), 'Outside shop');

        $linked = $this->insertCustomer('linked', $customerShopId, $groupId);
        $this->linkToBusinessEntity($linked, $this->insertBusinessEntity('Entity Shop Corp', $entityShopId), $roleId, isDefault: true);
        $withoutCompany = $this->insertCustomer('without-company', $customerShopId, $groupId);
        $this->insertCustomer('outside', $outsideShopId);

        $groupQueryBuilder = $this->createQueryBuilder(ShopConstraint::shopGroup($groupId));
        $rows = $this->fetchRowsById($groupQueryBuilder);
        $entityShopCustomers = $this->fetchCustomerIds($this->createQueryBuilder(ShopConstraint::shop($entityShopId)));
        $customerShopCustomers = $this->fetchCustomerIds($this->createQueryBuilder(ShopConstraint::shop($customerShopId)));

        $this->assertSame([$linked, $withoutCompany], array_keys($rows), 'A shop group should list the customers of all its shops, inactive ones included, and no others.');
        $this->assertSame('Entity shop', $rows[$linked]['shop_name'], 'The shop should come from the business entity, not from the customer.');
        $this->assertSame('Customer shop', $rows[$withoutCompany]['shop_name'], 'A customer without any business entity should be listed in their own shop.');
        $this->assertSame(2, $this->countRows($groupQueryBuilder), 'The count should cover the same shops as the rows.');
        $this->assertSame([$linked], $this->fetchCustomerIds($groupQueryBuilder, ['id_shop' => $entityShopId]), 'The shop filter should use the shop of the business entity.');
        $this->assertSame([$linked], $entityShopCustomers, 'A single shop should list the customers of its business entities, whatever their own shop.');
        $this->assertSame([$withoutCompany], $customerShopCustomers, 'A single shop should not list customers linked only to other shops.');
    }

    public function testShopFilterIsIgnoredWhenListCoversSingleShop(): void
    {
        $groupId = $this->insertShopGroup();
        $shopId = $this->insertShop($groupId, 'Own shop');
        $otherShopId = $this->insertShop($groupId, 'Other shop');
        $inShop = $this->insertCustomer('own-shop', $shopId, $groupId);

        $queryBuilder = $this->createQueryBuilder(ShopConstraint::shop($shopId));

        $this->assertSame([$inShop], $this->fetchCustomerIds($queryBuilder, ['id_shop' => $otherShopId]));
    }

    public function testDeletedDefaultBusinessEntityDoesNotAffectShop(): void
    {
        $roleId = $this->getRoleId(DefaultRole::BUYER);
        $groupId = $this->insertShopGroup();
        $customerShopId = $this->insertShop($groupId, 'Customer shop');
        $entityShopId = $this->insertShop($groupId, 'Entity shop');

        $customer = $this->insertCustomer('deleted-default', $customerShopId, $groupId);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Deleted Corp', $customerShopId, deleted: true), $roleId, isDefault: true);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Still Here Corp', $entityShopId), $roleId);

        $rows = $this->fetchRowsById($this->createQueryBuilder(ShopConstraint::shopGroup($groupId)));

        $this->assertSame('Still Here Corp', $rows[$customer]['company']);
        $this->assertSame('Entity shop', $rows[$customer]['shop_name'], 'The shop should come from the displayed business entity.');
    }

    public function testDeletedBusinessEntityDoesNotListCustomerInTheirOwnShop(): void
    {
        $roleId = $this->getRoleId(DefaultRole::BUYER);
        $groupId = $this->insertShopGroup();
        $customerShopId = $this->insertShop($groupId, 'Customer shop');
        $entityShopId = $this->insertShop($groupId, 'Entity shop');

        $customer = $this->insertCustomer('deleted-other', $customerShopId, $groupId);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Still Here Corp', $entityShopId), $roleId, isDefault: true);
        $this->linkToBusinessEntity($customer, $this->insertBusinessEntity('Deleted Corp', $entityShopId, deleted: true), $roleId);

        $customerShopQueryBuilder = $this->createQueryBuilder(ShopConstraint::shop($customerShopId));
        $entityShopQueryBuilder = $this->createQueryBuilder(ShopConstraint::shop($entityShopId));
        $groupQueryBuilder = $this->createQueryBuilder(ShopConstraint::shopGroup($groupId));

        $this->assertSame([], $this->fetchCustomerIds($customerShopQueryBuilder));
        $this->assertSame(0, $this->countRows($customerShopQueryBuilder));
        $this->assertSame([$customer], $this->fetchCustomerIds($entityShopQueryBuilder));
        $this->assertSame([], $this->fetchCustomerIds($groupQueryBuilder, ['id_shop' => $customerShopId]));
    }

    private function createSingleShopQueryBuilder(): CustomerB2bQueryBuilder
    {
        return $this->createQueryBuilder(ShopConstraint::shop(self::DEFAULT_SHOP_ID));
    }

    private function createQueryBuilder(ShopConstraint $shopConstraint): CustomerB2bQueryBuilder
    {
        /** @var LanguageContextBuilder $languageContextBuilder */
        $languageContextBuilder = self::getContainer()->get('test_language_context_builder');
        $languageContextBuilder->setLanguageId(self::CONTEXT_LANG_ID);

        return new CustomerB2bQueryBuilder(
            $this->connection,
            $this->dbPrefix,
            new DoctrineSearchCriteriaApplicator(),
            new DoctrineFilterApplicator(),
            $this->createShopContext($shopConstraint),
            $languageContextBuilder->build(),
        );
    }

    /**
     * {@see ShopContextBuilder} cannot be used: it reads the shop through another connection, which does not see the transaction.
     */
    private function createShopContext(ShopConstraint $shopConstraint): ShopContext
    {
        /** @var ShopListResolverInterface $shopListResolver */
        $shopListResolver = self::getContainer()->get(ShopListResolverInterface::class);
        /** @var Shop $shop */
        $shop = self::getContainer()
            ->get('doctrine')
            ->getManagerForClass(Shop::class)
            ->find(Shop::class, $shopListResolver->resolveRepresentativeShopId($shopConstraint));
        $shopGroup = $shop->getShopGroup();

        return new ShopContext(
            shopConstraint: $shopConstraint,
            id: $shop->getId(),
            name: $shop->getName(),
            shopGroupId: $shopGroup->getId(),
            categoryId: $shop->getIdCategory(),
            themeName: $shop->getThemeName(),
            color: $shop->getColor(),
            physicalUri: '/',
            virtualUri: '',
            domain: 'localhost',
            domainSSL: 'localhost',
            active: $shop->getActive(),
            secured: false,
            associatedShopIds: $shopListResolver->resolveShopIds($shopConstraint),
            isMultiShopEnabled: true,
            isMultiShopUsed: true,
            groupSharingStocks: $shopGroup->getShareStock(),
            groupSharingCustomers: $shopGroup->getShareCustomer(),
            groupSharingOrders: $shopGroup->getShareOrder(),
        );
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchRowsById(CustomerB2bQueryBuilder $queryBuilder, array $filters = []): array
    {
        $rows = $queryBuilder
            ->getSearchQueryBuilder($this->createSearchCriteria($filters))
            ->executeQuery()
            ->fetchAllAssociative();

        $rowsById = [];
        foreach ($rows as $row) {
            $rowsById[(int) $row['id_customer_b2b']] = $row;
        }

        return $rowsById;
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return int[]
     */
    private function fetchCustomerIds(CustomerB2bQueryBuilder $queryBuilder, array $filters = []): array
    {
        return array_keys($this->fetchRowsById($queryBuilder, $filters));
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function countRows(CustomerB2bQueryBuilder $queryBuilder, array $filters = []): int
    {
        return (int) $queryBuilder
            ->getCountQueryBuilder($this->createSearchCriteria($filters))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function createSearchCriteria(array $filters): SearchCriteria
    {
        return new SearchCriteria(['email' => self::EMAIL_MARKER] + $filters, 'id_customer_b2b', 'asc', 0, 100);
    }

    /**
     * @return int shop group ID
     */
    private function insertShopGroup(): int
    {
        $this->connection->insert($this->dbPrefix . 'shop_group', [
            'name' => 'Customer B2B grid test group',
            'color' => '',
            'share_customer' => 1,
            'share_order' => 0,
            'share_stock' => 0,
            'active' => 1,
            'deleted' => 0,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return int shop ID
     */
    private function insertShop(int $shopGroupId, string $name, bool $active = true): int
    {
        $this->connection->insert($this->dbPrefix . 'shop', [
            'id_shop_group' => $shopGroupId,
            'name' => $name,
            'color' => '',
            'id_category' => 2,
            'theme_name' => 'classic',
            'active' => (int) $active,
            'deleted' => 0,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return int B2B profile ID
     */
    private function insertCustomer(string $name, int $shopId = self::DEFAULT_SHOP_ID, int $shopGroupId = self::DEFAULT_SHOP_GROUP_ID, bool $deleted = false): int
    {
        $this->connection->insert($this->dbPrefix . 'customer', [
            'id_shop_group' => $shopGroupId,
            'id_shop' => $shopId,
            'id_gender' => 1,
            'id_default_group' => 3,
            'id_lang' => self::CONTEXT_LANG_ID,
            'firstname' => $name,
            'lastname' => $name,
            'email' => $name . self::EMAIL_MARKER,
            'passwd' => 'PrestaShopForever1_!',
            'active' => 1,
            'deleted' => (int) $deleted,
            'date_add' => '2026-01-01 00:00:00',
            'date_upd' => '2026-01-01 00:00:00',
        ]);
        $customerId = (int) $this->connection->lastInsertId();

        $this->connection->insert($this->dbPrefix . 'customer_b2b', [
            'id_customer' => $customerId,
            'status' => 'active',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return int business entity ID
     */
    private function insertBusinessEntity(string $name, int $shopId = self::DEFAULT_SHOP_ID, bool $deleted = false): int
    {
        $this->connection->insert($this->dbPrefix . 'business_entity', [
            'id_shop' => $shopId,
            'id_customer_group' => 3,
            'name' => $name,
            'status' => 'active',
            'deleted' => (int) $deleted,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkToBusinessEntity(int $customerId, int $businessEntityId, int $roleId, bool $isDefault = false): void
    {
        $this->connection->insert($this->dbPrefix . 'business_entity_customer_b2b', [
            'id_business_entity' => $businessEntityId,
            'id_customer_b2b' => $customerId,
            'id_role' => $roleId,
            'is_default' => (int) $isDefault,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    private function getRoleId(DefaultRole $role): int
    {
        return (int) $this->connection
            ->createQueryBuilder()
            ->select('r.id_role')
            ->from($this->dbPrefix . 'b2b_role', 'r')
            ->where('r.role = :role')
            ->setParameter('role', $role->value)
            ->executeQuery()
            ->fetchOne();
    }

    private function getRoleName(int $roleId): string
    {
        return (string) $this->connection
            ->createQueryBuilder()
            ->select('rl.name')
            ->from($this->dbPrefix . 'b2b_role_lang', 'rl')
            ->where('rl.id_role = :roleId')
            ->andWhere('rl.id_lang = :langId')
            ->setParameter('roleId', $roleId)
            ->setParameter('langId', self::CONTEXT_LANG_ID)
            ->executeQuery()
            ->fetchOne();
    }
}

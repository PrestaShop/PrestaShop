<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Repository;

use Cache;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Group as CustomerGroup;
use GroupReduction;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Adapter\CoreException;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CustomerGroupSettings;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotAddGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotUpdateGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\CategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Repository\AbstractMultiShopObjectModelRepository;

/**
 * Provides methods to access Group data storage
 */
class GroupRepository extends AbstractMultiShopObjectModelRepository
{
    private const PERCENT_RATIO = '100';

    public function __construct(
        private readonly Connection $connection,
        private readonly string $dbPrefix,
        private readonly ShopConfigurationInterface $configuration,
    ) {
    }

    /**
     * @param GroupId $customerGroupId
     *
     * @return CustomerGroup
     *
     * @throws CoreException
     * @throws GroupNotFoundException
     */
    public function get(GroupId $customerGroupId): CustomerGroup
    {
        /** @var CustomerGroup $customerGroup */
        $customerGroup = $this->getObjectModel(
            $customerGroupId->getValue(),
            CustomerGroup::class,
            GroupNotFoundException::class
        );

        return $customerGroup;
    }

    /**
     * @param GroupId $groupId
     *
     * @throws GroupNotFoundException
     */
    public function assertGroupExists(GroupId $groupId): void
    {
        $this->assertObjectModelExists(
            $groupId->getValue(),
            'group',
            GroupNotFoundException::class
        );
    }

    /**
     * @param CustomerGroup $customerGroup
     *
     * @return GroupId
     *
     * @throws CoreException
     */
    public function create(CustomerGroup $customerGroup): GroupId
    {
        $groupId = $this->addObjectModelToShops(
            $customerGroup,
            array_map(fn (int $shopId): ShopId => new ShopId($shopId), $customerGroup->id_shop_list),
            CannotAddGroupException::class
        );

        return new GroupId($groupId);
    }

    /**
     * @param int $customerGroupId
     *
     * @return int[]
     */
    public function getAssociatedShopIds(int $customerGroupId): array
    {
        return $this->getObjectModelAssociatedShopIds($customerGroupId, CustomerGroup::class);
    }

    /**
     * @param int[] $shopIds
     *
     * @return array<int, array{id_group: string, name: string}> groups associated to at least one of the shops, sorted by name
     */
    public function getNamesAssociatedToShops(int $languageId, array $shopIds): array
    {
        $shopAssociationQuery = $this->connection->createQueryBuilder()
            ->select('1')
            ->from($this->dbPrefix . 'group_shop', 'gs')
            ->where('gs.id_group = g.id_group')
            ->andWhere('gs.id_shop IN (:shopIds)')
        ;

        $qb = $this->connection->createQueryBuilder()
            ->select('g.id_group', 'gl.name')
            ->from($this->dbPrefix . 'group', 'g')
            ->innerJoin('g', $this->dbPrefix . 'group_lang', 'gl', 'gl.id_group = g.id_group AND gl.id_lang = :languageId')
            ->where('EXISTS (' . $shopAssociationQuery->getSQL() . ')')
            ->setParameter('languageId', $languageId)
            ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER)
            ->orderBy('gl.name', 'ASC')
            ->addOrderBy('g.id_group', 'ASC')
        ;

        return $qb->executeQuery()->fetchAllAssociative();
    }

    /**
     * @return array{visitors: int, guests: int, customers: int} the default groups of the constraint
     */
    public function getDefaultGroupIds(ShopConstraint $shopConstraint): array
    {
        return [
            'visitors' => (int) $this->configuration->get(CustomerGroupSettings::VISITORS_GROUP_KEY, null, $shopConstraint),
            'guests' => (int) $this->configuration->get(CustomerGroupSettings::GUESTS_GROUP_KEY, null, $shopConstraint),
            'customers' => (int) $this->configuration->get(CustomerGroupSettings::CUSTOMERS_GROUP_KEY, null, $shopConstraint),
        ];
    }

    /**
     * @param int[] $groupIds
     *
     * @return array<int, string> names indexed by group ID, a group that does not exist is left out
     */
    public function getNames(array $groupIds, int $languageId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('gl.id_group', 'gl.name')
            ->from($this->dbPrefix . 'group_lang', 'gl')
            ->where('gl.id_group IN (:groupIds)')
            ->andWhere('gl.id_lang = :languageId')
            ->setParameter('groupIds', $groupIds, ArrayParameterType::INTEGER)
            ->setParameter('languageId', $languageId)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_column($rows, 'name', 'id_group');
    }

    /**
     * Deleting a group affects every shop, so every stored value is checked, not only the one of the context.
     */
    public function isUsedAsDefaultGroup(int $groupId): bool
    {
        return in_array($groupId, $this->getIdsUsedAsDefaultGroup(), true);
    }

    /**
     * Every stored value counts, at every level: a shop group value overridden by all its shops is inherited again
     * as soon as one of them drops its override, or by a shop added to the group later.
     * Deleting a shop or a shop group leaves its configuration rows behind, so those are ignored.
     * Like in the legacy Configuration class, an ID of 0 means the same as NULL.
     *
     * @return int[] the visitors, guests and customers default groups for all shops, every shop group and every shop
     */
    public function getIdsUsedAsDefaultGroup(): array
    {
        $values = $this->connection->createQueryBuilder()
            ->select('DISTINCT c.value')
            ->from($this->dbPrefix . 'configuration', 'c')
            ->leftJoin('c', $this->dbPrefix . 'shop', 's', 's.id_shop = c.id_shop')
            ->leftJoin('c', $this->dbPrefix . 'shop_group', 'sg', 'sg.id_shop_group = c.id_shop_group')
            ->where('c.name IN (:keys)')
            ->andWhere('c.id_shop IS NULL OR c.id_shop = 0 OR s.id_shop IS NOT NULL')
            ->andWhere('c.id_shop_group IS NULL OR c.id_shop_group = 0 OR sg.id_shop_group IS NOT NULL')
            ->setParameter('keys', [CustomerGroupSettings::VISITORS_GROUP_KEY, CustomerGroupSettings::GUESTS_GROUP_KEY, CustomerGroupSettings::CUSTOMERS_GROUP_KEY], ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map('intval', $values)));
    }

    /**
     * @return int[]
     */
    public function getAuthorizedModuleIds(int $groupId, int $shopId): array
    {
        return array_map('intval', $this->connection->createQueryBuilder()
            ->select('mg.id_module')
            ->from($this->dbPrefix . 'module_group', 'mg')
            ->where('mg.id_group = :groupId')
            ->andWhere('mg.id_shop = :shopId')
            ->setParameter('groupId', $groupId)
            ->setParameter('shopId', $shopId)
            ->orderBy('mg.id_module', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn()
        );
    }

    /**
     * Replaces the modules authorized for the group on the shop.
     *
     * @param int[] $moduleIds
     */
    public function setAuthorizedModules(int $groupId, int $shopId, array $moduleIds): void
    {
        $this->connection->transactional(function () use ($groupId, $shopId, $moduleIds): void {
            $this->connection->createQueryBuilder()
                ->delete($this->dbPrefix . 'module_group')
                ->where('id_group = :groupId')
                ->andWhere('id_shop = :shopId')
                ->setParameter('groupId', $groupId)
                ->setParameter('shopId', $shopId)
                ->executeStatement()
            ;

            foreach ($moduleIds as $moduleId) {
                $this->connection->createQueryBuilder()
                    ->insert($this->dbPrefix . 'module_group')
                    ->values([
                        'id_module' => ':moduleId',
                        'id_shop' => ':shopId',
                        'id_group' => ':groupId',
                    ])
                    ->setParameter('moduleId', $moduleId)
                    ->setParameter('shopId', $shopId)
                    ->setParameter('groupId', $groupId)
                    ->executeStatement()
                ;
            }
        });
    }

    /**
     * Read from group_reduction, where a reduction is stored as a fraction (0.1 for 10%).
     *
     * @return array<int, DecimalNumber> reduction percents indexed by category ID
     */
    public function getCategoryReductions(int $groupId): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('gr.id_category, gr.reduction')
            ->from($this->dbPrefix . 'group_reduction', 'gr')
            ->where('gr.id_group = :groupId')
            ->setParameter('groupId', $groupId)
            ->orderBy('gr.id_group_reduction', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        $reductions = [];
        foreach ($rows as $row) {
            $reductions[(int) $row['id_category']] = (new DecimalNumber((string) $row['reduction']))->times(new DecimalNumber(self::PERCENT_RATIO));
        }

        return $reductions;
    }

    /**
     * Replaces all the category reductions of the group and grants the group access to their categories, like the
     * legacy page does. Each reduction is saved through the GroupReduction ObjectModel, which dispatches its
     * actionObject hooks and fills the product reduction cache (product_group_reduction_cache, highest reduction
     * of the product's categories) read by the price calculation.
     *
     * @param CategoryReduction[] $categoryReductions
     *
     * @throws CannotUpdateGroupException
     */
    public function setCategoryReductions(int $groupId, array $categoryReductions): void
    {
        $this->deleteGroupRows('group_reduction', $groupId);
        $this->deleteGroupRows('product_group_reduction_cache', $groupId);
        $this->addMissingCategoryAccess($groupId, array_map(
            static fn (CategoryReduction $categoryReduction): int => $categoryReduction->getCategoryId()->getValue(),
            $categoryReductions
        ));

        foreach ($categoryReductions as $categoryReduction) {
            $groupReduction = new GroupReduction();
            $groupReduction->id_group = $groupId;
            $groupReduction->id_category = $categoryReduction->getCategoryId()->getValue();
            $groupReduction->reduction = (float) (string) $categoryReduction->getReductionPercent()->dividedBy(new DecimalNumber(self::PERCENT_RATIO));

            $this->addObjectModel($groupReduction, CannotUpdateGroupException::class);
        }
    }

    /**
     * @param CustomerGroup $customerGroup
     */
    public function partialUpdate(CustomerGroup $customerGroup, array $propertiesToUpdate): void
    {
        $this->partiallyUpdateObjectModel($customerGroup, $propertiesToUpdate, CannotUpdateGroupException::class);
        $this->updateObjectModelShopAssociations((int) $customerGroup->id, CustomerGroup::class, $customerGroup->id_shop_list);
    }

    public function delete(GroupId $customerGroupId): void
    {
        $customerGroup = $this->get($customerGroupId);
        $shopIds = $this->getAssociatedShopIds($customerGroupId->getValue());
        $this->deleteObjectModelFromShops($customerGroup, array_map(fn (int $shopId): ShopId => new ShopId($shopId), $shopIds), CannotDeleteGroupException::class);
    }

    private function deleteGroupRows(string $table, int $groupId): void
    {
        $this->connection->createQueryBuilder()
            ->delete($this->dbPrefix . $table)
            ->where('id_group = :groupId')
            ->setParameter('groupId', $groupId)
            ->executeStatement()
        ;
    }

    /**
     * @param int[] $categoryIds
     */
    private function addMissingCategoryAccess(int $groupId, array $categoryIds): void
    {
        if (empty($categoryIds)) {
            return;
        }

        $accessibleCategoryIds = array_map('intval', $this->connection->createQueryBuilder()
            ->select('cg.id_category')
            ->from($this->dbPrefix . 'category_group', 'cg')
            ->where('cg.id_group = :groupId')
            ->andWhere('cg.id_category IN (:categoryIds)')
            ->setParameter('groupId', $groupId)
            ->setParameter('categoryIds', $categoryIds, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchFirstColumn()
        );

        foreach (array_diff($categoryIds, $accessibleCategoryIds) as $categoryId) {
            $this->connection->createQueryBuilder()
                ->insert($this->dbPrefix . 'category_group')
                ->values([
                    'id_category' => ':categoryId',
                    'id_group' => ':groupId',
                ])
                ->setParameter('categoryId', $categoryId)
                ->setParameter('groupId', $groupId)
                ->executeStatement()
            ;
            // Category::getGroups() caches the groups for the whole request
            Cache::clean('Category::getGroups_' . $categoryId);
        }
    }
}

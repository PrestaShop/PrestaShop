<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Group as CustomerGroup;
use PrestaShop\PrestaShop\Adapter\CoreException;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CustomerGroupSettings;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotAddGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotUpdateGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Repository\AbstractMultiShopObjectModelRepository;

/**
 * Provides methods to access Group data storage
 */
class GroupRepository extends AbstractMultiShopObjectModelRepository
{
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
            array_map(fn (int $shopId) => new ShopId($shopId), $customerGroup->id_shop_list),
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
     * @param int[] $shopIds
     *
     * @return int[] modules authorized on at least one of the shops
     */
    public function getAuthorizedModuleIds(int $groupId, array $shopIds): array
    {
        if (empty($shopIds)) {
            return [];
        }

        return array_map('intval', $this->connection->createQueryBuilder()
            ->select('DISTINCT mg.id_module')
            ->from($this->dbPrefix . 'module_group', 'mg')
            ->where('mg.id_group = :groupId')
            ->andWhere('mg.id_shop IN (:shopIds)')
            ->setParameter('groupId', $groupId)
            ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER)
            ->orderBy('mg.id_module', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn()
        );
    }

    /**
     * Replaces the modules authorized for the group on the given shops.
     *
     * @param int[] $moduleIds
     * @param int[] $shopIds
     */
    public function setAuthorizedModules(int $groupId, array $moduleIds, array $shopIds): void
    {
        if (empty($shopIds)) {
            return;
        }

        $this->connection->transactional(function () use ($groupId, $moduleIds, $shopIds): void {
            $this->connection->createQueryBuilder()
                ->delete($this->dbPrefix . 'module_group')
                ->where('id_group = :groupId')
                ->andWhere('id_shop IN (:shopIds)')
                ->setParameter('groupId', $groupId)
                ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER)
                ->executeStatement()
            ;

            foreach ($moduleIds as $moduleId) {
                foreach ($shopIds as $shopId) {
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
            }
        });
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
        $this->deleteObjectModelFromShops($customerGroup, array_map(fn (int $shopId) => new ShopId($shopId), $shopIds), CannotDeleteGroupException::class);
    }
}

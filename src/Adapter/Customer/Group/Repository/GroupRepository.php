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
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotAddGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotUpdateGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;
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
    public function getNamesAssociatedToShops(LanguageId $languageId, array $shopIds): array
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
            ->setParameter('languageId', $languageId->getValue())
            ->setParameter('shopIds', $shopIds, ArrayParameterType::INTEGER)
            ->orderBy('gl.name', 'ASC')
            ->addOrderBy('g.id_group', 'ASC')
        ;

        return $qb->executeQuery()->fetchAllAssociative();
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

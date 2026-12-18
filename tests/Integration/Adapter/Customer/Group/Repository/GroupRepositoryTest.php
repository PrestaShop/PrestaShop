<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Customer\Group\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CustomerGroupSettings;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GroupRepositoryTest extends KernelTestCase
{
    private const MISSING_ID = 9999;
    private const EXISTING_SHOP_ID = 1;
    private const EXISTING_SHOP_GROUP_ID = 1;

    private const GROUP_OF_EXISTING_SHOP = 901;
    private const GROUP_OF_EXISTING_SHOP_GROUP = 902;
    private const GROUP_OF_DELETED_SHOP = 903;
    private const GROUP_OF_DELETED_SHOP_GROUP = 904;
    private const GROUP_OF_SHOP_GROUP_WITH_ZERO_SHOP = 905;
    private const GROUP_OF_ALL_SHOPS_WITH_ZEROS = 906;

    private GroupRepository $groupRepository;
    private Connection $connection;
    private string $dbPrefix;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $this->groupRepository = $container->get(GroupRepository::class);
        $this->connection = $container->get('doctrine.dbal.default_connection');
        $this->dbPrefix = $container->getParameter('database_prefix');

        $this->insertDefaultGroupRow(CustomerGroupSettings::CUSTOMERS_GROUP_KEY, self::GROUP_OF_EXISTING_SHOP, self::EXISTING_SHOP_GROUP_ID, self::EXISTING_SHOP_ID);
        $this->insertDefaultGroupRow(CustomerGroupSettings::GUESTS_GROUP_KEY, self::GROUP_OF_EXISTING_SHOP_GROUP, self::EXISTING_SHOP_GROUP_ID, null);
        $this->insertDefaultGroupRow(CustomerGroupSettings::CUSTOMERS_GROUP_KEY, self::GROUP_OF_DELETED_SHOP, self::EXISTING_SHOP_GROUP_ID, self::MISSING_ID);
        $this->insertDefaultGroupRow(CustomerGroupSettings::VISITORS_GROUP_KEY, self::GROUP_OF_DELETED_SHOP_GROUP, self::MISSING_ID, null);
        $this->insertDefaultGroupRow(CustomerGroupSettings::CUSTOMERS_GROUP_KEY, self::GROUP_OF_SHOP_GROUP_WITH_ZERO_SHOP, self::EXISTING_SHOP_GROUP_ID, 0);
        $this->insertDefaultGroupRow(CustomerGroupSettings::CUSTOMERS_GROUP_KEY, self::GROUP_OF_ALL_SHOPS_WITH_ZEROS, 0, 0);
    }

    protected function tearDown(): void
    {
        $this->connection->createQueryBuilder()
            ->delete($this->dbPrefix . 'configuration')
            ->where('name IN (:keys)')
            ->andWhere('value IN (:values)')
            ->setParameter('keys', [CustomerGroupSettings::VISITORS_GROUP_KEY, CustomerGroupSettings::GUESTS_GROUP_KEY, CustomerGroupSettings::CUSTOMERS_GROUP_KEY], ArrayParameterType::STRING)
            ->setParameter('values', [self::GROUP_OF_EXISTING_SHOP, self::GROUP_OF_EXISTING_SHOP_GROUP, self::GROUP_OF_DELETED_SHOP, self::GROUP_OF_DELETED_SHOP_GROUP, self::GROUP_OF_SHOP_GROUP_WITH_ZERO_SHOP, self::GROUP_OF_ALL_SHOPS_WITH_ZEROS], ArrayParameterType::INTEGER)
            ->executeStatement();

        parent::tearDown();
    }

    public function testDefaultGroupsOfDeletedShopsAreIgnored(): void
    {
        $usedIds = $this->groupRepository->getIdsUsedAsDefaultGroup();

        $this->assertContains(self::GROUP_OF_EXISTING_SHOP, $usedIds);
        $this->assertContains(self::GROUP_OF_EXISTING_SHOP_GROUP, $usedIds);
        $this->assertNotContains(self::GROUP_OF_DELETED_SHOP, $usedIds);
        $this->assertNotContains(self::GROUP_OF_DELETED_SHOP_GROUP, $usedIds);
        $this->assertFalse($this->groupRepository->isUsedAsDefaultGroup(self::GROUP_OF_DELETED_SHOP));
    }

    public function testZeroShopAndShopGroupIdsAreReadLikeNull(): void
    {
        $this->assertTrue($this->groupRepository->isUsedAsDefaultGroup(self::GROUP_OF_SHOP_GROUP_WITH_ZERO_SHOP));
        $this->assertTrue($this->groupRepository->isUsedAsDefaultGroup(self::GROUP_OF_ALL_SHOPS_WITH_ZEROS));
    }

    private function insertDefaultGroupRow(string $key, int $groupId, ?int $shopGroupId, ?int $shopId): void
    {
        $this->connection->insert($this->dbPrefix . 'configuration', [
            'name' => $key,
            'value' => (string) $groupId,
            'id_shop_group' => $shopGroupId,
            'id_shop' => $shopId,
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ]);
    }
}

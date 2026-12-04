<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\DefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Reads the visitors, guests and customers default groups stored in the configuration.
 */
final class DefaultCustomerGroupsRepository
{
    public const VISITORS_GROUP_KEY = 'PS_UNIDENTIFIED_GROUP';
    public const GUESTS_GROUP_KEY = 'PS_GUEST_GROUP';
    public const CUSTOMERS_GROUP_KEY = 'PS_CUSTOMER_GROUP';

    public function __construct(
        private readonly ShopConfigurationInterface $configuration,
        private readonly Connection $connection,
        private readonly string $dbPrefix,
    ) {
    }

    public function get(ShopConstraint $shopConstraint): DefaultCustomerGroups
    {
        return new DefaultCustomerGroups(
            (int) $this->configuration->get(self::VISITORS_GROUP_KEY, null, $shopConstraint),
            (int) $this->configuration->get(self::GUESTS_GROUP_KEY, null, $shopConstraint),
            (int) $this->configuration->get(self::CUSTOMERS_GROUP_KEY, null, $shopConstraint)
        );
    }

    /**
     * Deleting a group affects every shop, so every stored value is checked, not only the one of the context.
     */
    public function isUsedAsDefaultGroup(GroupId $groupId): bool
    {
        return in_array($groupId->getValue(), $this->getIdsUsedAsDefaultGroup(), true);
    }

    /**
     * Every stored value counts, at every level: a shop group value overridden by all its shops is inherited again
     * as soon as one of them drops its override, or by a shop added to the group later.
     *
     * @return int[] the visitors, guests and customers default groups for all shops, every shop group and every shop
     */
    public function getIdsUsedAsDefaultGroup(): array
    {
        $values = $this->connection->createQueryBuilder()
            ->select('DISTINCT c.value')
            ->from($this->dbPrefix . 'configuration', 'c')
            ->where('c.name IN (:keys)')
            ->setParameter('keys', [self::VISITORS_GROUP_KEY, self::GUESTS_GROUP_KEY, self::CUSTOMERS_GROUP_KEY], ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_unique(array_map('intval', $values)));
    }
}

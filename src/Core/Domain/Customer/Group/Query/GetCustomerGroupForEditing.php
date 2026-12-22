<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query;

use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;

class GetCustomerGroupForEditing
{
    /**
     * @var GroupId
     */
    private $customerGroupId;

    private ?ShopId $shopId;

    /**
     * @param int|null $shopId the shop the authorized modules are read for, they are not read without it
     */
    public function __construct(
        int $customerGroupId,
        ?int $shopId,
    ) {
        $this->customerGroupId = new GroupId($customerGroupId);
        $this->shopId = null === $shopId ? null : new ShopId($shopId);
    }

    /**
     * @return GroupId
     */
    public function getCustomerGroupId(): GroupId
    {
        return $this->customerGroupId;
    }

    public function getShopId(): ?ShopId
    {
        return $this->shopId;
    }
}

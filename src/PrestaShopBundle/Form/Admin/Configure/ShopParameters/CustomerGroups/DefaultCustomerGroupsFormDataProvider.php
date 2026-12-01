<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups;

use PrestaShop\PrestaShop\Core\Configuration\DataConfigurationInterface;
use PrestaShop\PrestaShop\Core\Form\FormDataProviderInterface;

final class DefaultCustomerGroupsFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly DataConfigurationInterface $defaultCustomerGroupsConfiguration,
    ) {
    }

    public function getData(): array
    {
        return $this->defaultCustomerGroupsConfiguration->getConfiguration();
    }

    public function setData(array $data): array
    {
        return $this->defaultCustomerGroupsConfiguration->updateConfiguration($data);
    }
}

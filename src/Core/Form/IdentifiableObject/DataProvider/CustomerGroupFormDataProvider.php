<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataProvider;

use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

final class CustomerGroupFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly CommandBusInterface $queryBus,
        private readonly ConfigurationInterface $configuration,
        private readonly ShopContext $shopContext,
        private readonly EmployeeContext $employeeContext,
    ) {
    }

    public function getData($id): array
    {
        $contextShopIds = $this->getAuthorizedContextShopIds();
        /** @var EditableCustomerGroup $customerGroup */
        $customerGroup = $this->queryBus->handle(new GetCustomerGroupForEditing((int) $id, ShopCollection::shops($contextShopIds)));

        return [
            'name' => $customerGroup->getLocalizedNames(),
            'reduction' => (float) (string) $customerGroup->getReduction(),
            'price_display_method' => $customerGroup->displayPriceTaxExcluded() ? CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED : CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => $customerGroup->showPrice(),
            'shop_association' => $customerGroup->getShopIds(),
            'category_reductions' => array_map(
                static fn (EditableCategoryReduction $categoryReduction): array => [
                    'category_id' => $categoryReduction->getCategoryId(),
                    'reduction' => (float) (string) $categoryReduction->getReductionPercent(),
                ],
                $customerGroup->getCategoryReductions()
            ),
            // Null when the group has no shop in the context: there are no modules to read nor to switch
            'authorized_modules' => empty(array_intersect($customerGroup->getShopIds(), $contextShopIds)) ? null : $customerGroup->getAuthorizedModuleIds(),
        ];
    }

    public function getDefaultData(): array
    {
        return [
            'reduction' => 0,
            'price_display_method' => (int) $this->configuration->get('PRICE_DISPLAY_METHOD'),
            'show_prices' => true,
            'shop_association' => $this->shopContext->getAssociatedShopIds(),
        ];
    }

    /**
     * A shop group context can hold shops the employee has no access to.
     *
     * @return int[]
     */
    private function getAuthorizedContextShopIds(): array
    {
        return array_values(array_filter(
            $this->shopContext->getAssociatedShopIds(),
            fn (int $shopId): bool => $this->employeeContext->hasAuthorizationOnShop($shopId)
        ));
    }
}

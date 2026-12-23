<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataProvider;

use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

final class CustomerGroupFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly CommandBusInterface $queryBus,
        private readonly ConfigurationInterface $configuration,
        private readonly ShopContext $shopContext,
    ) {
    }

    public function getData($id): array
    {
        // The modules are only read, and edited, for a single shop
        $shopId = $this->shopContext->getShopConstraint()->isSingleShopContext() ? $this->shopContext->getId() : null;
        /** @var EditableCustomerGroup $customerGroup */
        $customerGroup = $this->queryBus->handle(new GetCustomerGroupForEditing((int) $id, $shopId));

        return [
            'name' => $customerGroup->getLocalizedNames(),
            'reduction' => (float) (string) $customerGroup->getReduction(),
            'price_display_method' => $customerGroup->displayPriceTaxExcluded() ? CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED : CustomerGroupType::PRICE_DISPLAY_TAX_INCLUDED,
            'show_prices' => $customerGroup->showPrices(),
            'shop_association' => $customerGroup->getShopIds(),
            'category_reductions' => array_map(
                static fn (EditableCategoryReduction $categoryReduction): array => [
                    'category_id' => $categoryReduction->getCategoryId(),
                    'reduction' => (float) (string) $categoryReduction->getReductionPercent(),
                ],
                $customerGroup->getCategoryReductions()
            ),
            'authorized_modules' => $customerGroup->getAuthorizedModuleIds(),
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
}

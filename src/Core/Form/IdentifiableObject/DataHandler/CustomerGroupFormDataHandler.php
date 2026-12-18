<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

final class CustomerGroupFormDataHandler implements FormDataHandlerInterface
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly CommandBusInterface $queryBus,
        private readonly ShopContext $shopContext,
        private readonly EmployeeContext $employeeContext,
    ) {
    }

    public function create(array $data): int
    {
        $command = new AddCustomerGroupCommand(
            $data['name'],
            new DecimalNumber((string) $data['reduction']),
            CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED === (int) $data['price_display_method'],
            (bool) $data['show_prices'],
            array_map('intval', $data['shop_association'] ?? $this->shopContext->getAssociatedShopIds())
        );

        /** @var GroupId $groupId */
        $groupId = $this->commandBus->handle($command);

        return $groupId->getValue();
    }

    public function update($id, array $data): void
    {
        $command = (new EditCustomerGroupCommand((int) $id))
            ->setLocalizedNames($data['name'])
            ->setReductionPercent(new DecimalNumber((string) $data['reduction']))
            ->setDisplayPriceTaxExcluded(CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED === (int) $data['price_display_method'])
            ->setShowPrice((bool) $data['show_prices'])
        ;
        if (isset($data['shop_association'])) {
            $command->setShopIds(array_values(array_unique(array_merge(
                array_map('intval', $data['shop_association']),
                $this->getUnauthorizedShopIds((int) $id)
            ))));
        }
        if (isset($data['category_reductions'])) {
            $command->setCategoryReductions(array_map(
                static fn (array $categoryReduction): array => [
                    'categoryId' => (int) $categoryReduction['category_id'],
                    'reduction' => (string) $categoryReduction['reduction'],
                ],
                array_values($data['category_reductions'])
            ));
        }
        if (isset($data['authorized_modules'])) {
            // The form displays the modules authorized on the shops of the context
            $command->setAuthorizedModuleIds(
                array_map('intval', $data['authorized_modules']),
                ShopCollection::shops($this->getAuthorizedContextShopIds())
            );
        }

        $this->commandBus->handle($command);
    }

    /**
     * The form does not display the shops the employee has no access to, so their association must be kept.
     *
     * @return int[]
     */
    private function getUnauthorizedShopIds(int $groupId): array
    {
        /** @var EditableCustomerGroup $customerGroup */
        $customerGroup = $this->queryBus->handle(new GetCustomerGroupForEditing($groupId, ShopConstraint::allShops()));

        return array_filter(
            array_map('intval', $customerGroup->getShopIds()),
            fn (int $shopId): bool => !$this->employeeContext->hasAuthorizationOnShop($shopId)
        );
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

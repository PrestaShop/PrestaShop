<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler;

use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\SetCustomerGroupAuthorizedModulesCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\SetCustomerGroupCategoryReductionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups\CustomerGroupType;

final class CustomerGroupFormDataHandler implements FormDataHandlerInterface
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly ShopContext $shopContext,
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
        // Every command is built first, so a value its constructor refuses stops the save before any command is dispatched
        $modulesCommand = isset($data['authorized_modules']) ? new SetCustomerGroupAuthorizedModulesCommand(
            (int) $id,
            array_map('intval', $data['authorized_modules']),
            $this->shopContext->getShopConstraint()
        ) : null;

        $editCommand = (new EditCustomerGroupCommand((int) $id))
            ->setLocalizedNames($data['name'])
            ->setReductionPercent(new DecimalNumber((string) $data['reduction']))
            ->setDisplayPriceTaxExcluded(CustomerGroupType::PRICE_DISPLAY_TAX_EXCLUDED === (int) $data['price_display_method'])
            ->setShowPrice((bool) $data['show_prices'])
        ;
        if (isset($data['shop_association'])) {
            $editCommand->setShopIds(array_map('intval', $data['shop_association']));
        }

        $reductionsCommand = isset($data['category_reductions']) ? new SetCustomerGroupCategoryReductionsCommand(
            (int) $id,
            array_map(
                static fn (array $categoryReduction): array => [
                    'category_id' => (int) $categoryReduction['category_id'],
                    'reduction' => (string) $categoryReduction['reduction'],
                ],
                array_values($data['category_reductions'])
            )
        ) : null;

        // First, like the legacy page: they do not depend on the shops, and a category deleted meanwhile stops the save
        if (null !== $reductionsCommand) {
            $this->commandBus->handle($reductionsCommand);
        }
        // Before the edition: the switches only apply to the shops the form displayed them for, the shops the edition
        // adds to the group get every installed module
        if (null !== $modulesCommand) {
            $this->commandBus->handle($modulesCommand);
        }
        $this->commandBus->handle($editCommand);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Customer\Group\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\CategoryReductionRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Validate\CustomerGroupValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\SetCustomerGroupCategoryReductionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CommandHandler\SetCustomerGroupCategoryReductionsHandlerInterface;

#[AsCommandHandler]
final class SetCustomerGroupCategoryReductionsHandler implements SetCustomerGroupCategoryReductionsHandlerInterface
{
    public function __construct(
        private readonly CustomerGroupValidator $customerGroupValidator,
        private readonly GroupRepository $customerGroupRepository,
        private readonly CategoryReductionRepository $categoryReductionRepository,
    ) {
    }

    public function handle(SetCustomerGroupCategoryReductionsCommand $command): void
    {
        $this->customerGroupRepository->assertGroupExists($command->getCustomerGroupId());
        $this->customerGroupValidator->validateCategoryReductions($command->getCategoryReductions());

        $reductionPercents = [];
        foreach ($command->getCategoryReductions() as $categoryReduction) {
            $reductionPercents[$categoryReduction->getCategoryId()->getValue()] = $categoryReduction->getReductionPercent();
        }
        $this->categoryReductionRepository->setCategoryReductions($command->getCustomerGroupId()->getValue(), $reductionPercents);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\CustomerGroupRepository;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;
use PrestaShop\PrestaShop\Core\Form\FormChoiceFormatter;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;

/**
 * Customer groups associated to at least one shop of the context, sorted by name.
 */
final class CustomerGroupChoiceProvider implements FormChoiceProviderInterface
{
    public function __construct(
        private readonly CustomerGroupRepository $customerGroupRepository,
        private readonly LanguageContext $languageContext,
        private readonly ShopContext $shopContext,
    ) {
    }

    public function getChoices(): array
    {
        $groups = $this->customerGroupRepository->getNamesAssociatedToShops(
            new LanguageId($this->languageContext->getId()),
            $this->shopContext->getAssociatedShopIds()
        );

        // Group names are not unique: the formatter suffixes the duplicates with their id so none is lost
        return array_map('intval', FormChoiceFormatter::formatFormChoices($groups, 'id_group', 'name', false));
    }
}

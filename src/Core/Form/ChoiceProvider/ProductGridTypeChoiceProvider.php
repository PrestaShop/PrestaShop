<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Product types of the product grid (filter choices and column labels).
 */
final class ProductGridTypeChoiceProvider implements FormChoiceProviderInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * All types are listed, even when the combinations feature is disabled, since existing products keep their type.
     *
     * @return array<string, string>
     */
    public function getChoices(): array
    {
        return [
            $this->translator->trans('Standard product', [], 'Admin.Catalog.Feature') => ProductType::TYPE_STANDARD,
            $this->translator->trans('Product with combinations', [], 'Admin.Catalog.Feature') => ProductType::TYPE_COMBINATIONS,
            $this->translator->trans('Pack of products', [], 'Admin.Catalog.Feature') => ProductType::TYPE_PACK,
            $this->translator->trans('Virtual product', [], 'Admin.Catalog.Feature') => ProductType::TYPE_VIRTUAL,
        ];
    }
}

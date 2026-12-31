<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Sell\Product;

use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Product type filter of the product grid.
 */
final class ProductTypeChoiceType extends AbstractType
{
    public function __construct(
        private readonly FormChoiceProviderInterface $productTypeChoiceProvider,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => $this->productTypeChoiceProvider->getChoices(),
            'required' => false,
            'placeholder' => $this->translator->trans('All', [], 'Admin.Global'),
            'translation_domain' => false,
        ]);
    }
}

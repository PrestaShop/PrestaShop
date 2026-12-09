<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups;

use PrestaShopBundle\Form\Admin\Type\CategoryChoiceTreeType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Unmapped inputs shown in the "New group category discount" modal, the JS turns them into a category reduction row.
 */
final class CategoryReductionPickerType extends TranslatorAwareType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category', CategoryChoiceTreeType::class, [
                'label' => $this->trans('Category', 'Admin.Global'),
                'required' => false,
            ])
            ->add('reduction', NumberType::class, [
                'label' => $this->trans('Discount', 'Admin.Global'),
                'unit' => '%',
                'scale' => 2,
                'required' => false,
            ])
        ;
    }

    public function getBlockPrefix(): string
    {
        return 'customer_group_category_reduction_picker';
    }
}

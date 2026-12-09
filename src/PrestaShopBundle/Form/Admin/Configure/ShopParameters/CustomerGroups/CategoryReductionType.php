<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups;

use PrestaShop\PrestaShop\Adapter\Category\Repository\CategoryRepository;
use PrestaShop\PrestaShop\Core\Context\LanguageContext;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\ValueObject\CategoryId;
use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One category reduction row: the category breadcrumb is exposed to the view, the prototype row gets it from the JS.
 */
final class CategoryReductionType extends TranslatorAwareType
{
    public function __construct(
        TranslatorInterface $translator,
        array $locales,
        private readonly CategoryRepository $categoryRepository,
        private readonly LanguageContext $languageContext,
    ) {
        parent::__construct($translator, $locales);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category_id', HiddenType::class)
            ->add('reduction', NumberType::class, [
                'label' => false,
                'unit' => '%',
                'scale' => 2,
                'constraints' => [
                    new NotBlank(),
                    new Range([
                        'min' => 0,
                        'max' => 100,
                        'notInRangeMessage' => $this->trans(
                            'The discount value is incorrect (must be a percentage).',
                            'Admin.Shopparameters.Notification'
                        ),
                    ]),
                ],
            ])
        ;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['breadcrumb'] = [];
        $categoryId = (int) ($form->get('category_id')->getData() ?? 0);
        if ($categoryId <= 0) {
            return;
        }

        try {
            $view->vars['breadcrumb'] = $this->categoryRepository->getBreadcrumbNames(
                new CategoryId($categoryId),
                new LanguageId($this->languageContext->getId())
            );
        } catch (CategoryException) {
            $view->vars['breadcrumb'] = [$categoryId => sprintf('#%d', $categoryId)];
        }
    }

    public function getBlockPrefix(): string
    {
        return 'customer_group_category_reduction';
    }
}

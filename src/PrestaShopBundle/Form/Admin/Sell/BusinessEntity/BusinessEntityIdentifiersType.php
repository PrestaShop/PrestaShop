<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\BusinessIdentifierChoiceProvider;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use PrestaShopBundle\Form\Admin\Type\IconButtonType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class BusinessEntityIdentifiersType extends TranslatorAwareType
{
    public function __construct(
        TranslatorInterface $translator,
        array $locales,
        private readonly BusinessIdentifierChoiceProvider $businessIdentifierChoiceProvider,
        private readonly BusinessIdentifierRepository $businessIdentifierRepository,
        private readonly RouterInterface $router,
    ) {
        parent::__construct($translator, $locales);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS, CollectionType::class, [
                'label' => $this->trans('Business ID', 'Admin.Orderscustomers.Feature'),
                'entry_type' => BusinessEntityIdentifierType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => true,
                'block_prefix' => 'business_entity_identifier_collection',
                'error_bubbling' => false,
                'constraints' => [
                    new Count(
                        min: 1,
                        minMessage: $this->trans('You must add at least one business ID.', 'Admin.Notifications.Error')
                    ),
                    new Callback($this->uniqueTypeValidator()),
                ],
                'attr' => [
                    'class' => 'row js-business-entity-identifiers',
                    'data-check-duplicate-url' => $this->router->generate('admin_business_entities_check_duplicate_identifiers'),
                    'data-modal-title' => $this->trans('Business ID(s) already in use', 'Admin.Orderscustomers.Feature'),
                    'data-modal-line' => $this->trans('%identifier% %value% is already used by %business_entity% in the same country.', 'Admin.Orderscustomers.Notification'),
                    'data-modal-apply' => $this->trans('Continue', 'Admin.Actions'),
                    'data-modal-cancel' => $this->trans('Cancel', 'Admin.Actions'),
                ],
            ])
            ->add(BusinessEntityGeneralInformationType::FIELD_IDENTIFIER_SELECTOR, ChoiceType::class, [
                'label' => false,
                'choices' => $this->businessIdentifierChoiceProvider->getChoices(),
                'placeholder' => $this->trans('Select', 'Admin.Actions'),
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'class' => 'js-business-entity-identifier-selector',
                    'aria-label' => $this->trans('Business ID', 'Admin.Orderscustomers.Feature'),
                ],
            ])
            ->add(BusinessEntityGeneralInformationType::FIELD_ADD_IDENTIFIER, IconButtonType::class, [
                'label' => $this->trans('Add business ID', 'Admin.Orderscustomers.Feature'),
                'icon' => 'add',
                'attr' => ['class' => 'btn-outline-secondary mb-3 js-business-entity-identifier-add'],
            ]);
    }

    /**
     * @return callable(array<int|string, array<string, mixed>>|null, ExecutionContextInterface): void
     */
    private function uniqueTypeValidator(): callable
    {
        $message = $this->trans('A business ID cannot be added twice.', 'Admin.Notifications.Error');

        return static function (?array $rows, ExecutionContextInterface $context) use ($message): void {
            $seen = [];
            foreach ((array) $rows as $index => $row) {
                $typeId = trim((string) ($row[BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID] ?? ''));
                if ('' === $typeId) {
                    continue;
                }
                if (isset($seen[$typeId])) {
                    $context->buildViolation($message)
                        ->atPath(sprintf('[%s][%s]', $index, BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID))
                        ->addViolation();
                    continue;
                }
                $seen[$typeId] = true;
            }
        };
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $labelsByTypeId = [];
        foreach ($view[BusinessEntityGeneralInformationType::FIELD_IDENTIFIER_SELECTOR]->vars['choices'] as $choiceOrGroup) {
            foreach ($choiceOrGroup instanceof ChoiceGroupView ? $choiceOrGroup->choices : [$choiceOrGroup] as $choice) {
                $labelsByTypeId[$choice->value] = $choice->label;
            }
        }

        $identifiersView = $view[BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS];
        foreach ($identifiersView as $identifierView) {
            $typeId = (string) $identifierView[BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID]->vars['value'];
            $identifierView->vars['type_label'] = $labelsByTypeId[$typeId]
                ?? $this->businessIdentifierRepository->find((int) $typeId)?->getLabel()
                ?? '';
        }

        $rowKeys = array_keys($identifiersView->children);
        $identifiersView->vars['next_index'] = $rowKeys ? max(array_map(intval(...), $rowKeys)) + 1 : 0;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver->setDefaults([
            'inherit_data' => true,
            'form_theme' => '@PrestaShop/Admin/Sell/BusinessEntity/FormTheme/identifiers.html.twig',
        ]);
    }
}

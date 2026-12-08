<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\ShopParameters\CustomerGroups;

use PrestaShop\PrestaShop\Adapter\Customer\Group\DefaultCustomerGroupsConfiguration;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Form\Admin\Type\MultistoreConfigurationType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Default groups options" block of the "Shop Parameters > Customer Settings > Groups" page.
 */
final class DefaultCustomerGroupsType extends TranslatorAwareType
{
    public function __construct(
        TranslatorInterface $translator,
        array $locales,
        private readonly FormChoiceProviderInterface $customerGroupChoiceProvider,
    ) {
        parent::__construct($translator, $locales);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = $this->customerGroupChoiceProvider->getChoices();
        $configurationKeys = DefaultCustomerGroupsConfiguration::CONFIGURATION_KEYS;

        $builder
            ->add(DefaultCustomerGroupsConfiguration::FIELD_VISITORS_GROUP, ChoiceType::class, [
                'choices' => $choices,
                'label' => $this->trans('Visitors group', 'Admin.Shopparameters.Feature'),
                'help' => $this->trans('The group defined for your un-identified visitors.', 'Admin.Shopparameters.Help'),
                'multistore_configuration_key' => $configurationKeys[DefaultCustomerGroupsConfiguration::FIELD_VISITORS_GROUP],
            ])
            ->add(DefaultCustomerGroupsConfiguration::FIELD_GUESTS_GROUP, ChoiceType::class, [
                'choices' => $choices,
                'label' => $this->trans('Guests group', 'Admin.Shopparameters.Feature'),
                'help' => $this->trans('The group defined for your identified guest customers (used in guest checkout).', 'Admin.Shopparameters.Help'),
                'multistore_configuration_key' => $configurationKeys[DefaultCustomerGroupsConfiguration::FIELD_GUESTS_GROUP],
            ])
            ->add(DefaultCustomerGroupsConfiguration::FIELD_CUSTOMERS_GROUP, ChoiceType::class, [
                'choices' => $choices,
                'label' => $this->trans('Customers group', 'Admin.Shopparameters.Feature'),
                'help' => $this->trans('The group defined for your identified registered customers.', 'Admin.Shopparameters.Help'),
                'multistore_configuration_key' => $configurationKeys[DefaultCustomerGroupsConfiguration::FIELD_CUSTOMERS_GROUP],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'Admin.Shopparameters.Feature',
        ]);
    }

    /**
     * @see MultistoreConfigurationTypeExtension
     */
    public function getParent(): string
    {
        return MultistoreConfigurationType::class;
    }
}

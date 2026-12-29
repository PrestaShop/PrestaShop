<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Improve\International\Locations;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DefaultLanguage;
use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\TypedRegex;
use PrestaShop\PrestaShop\Core\Form\ConfigurableFormChoiceProviderInterface;
use PrestaShopBundle\Form\Admin\Type\CurrencyChoiceType;
use PrestaShopBundle\Form\Admin\Type\ShopChoiceTreeType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

class CountryType extends AbstractType
{
    /**
     * @var TranslatorInterface
     */
    protected $translator;

    /**
     * @var bool
     */
    protected $isMultistoreEnabled;

    /**
     * @var ConfigurableFormChoiceProviderInterface
     */
    protected $zoneChoiceProvider;

    /**
     * ZoneType constructor.
     */
    public function __construct(
        TranslatorInterface $translator,
        bool $isMultistoreEnabled,
        ConfigurableFormChoiceProviderInterface $zoneChoiceProvider
    ) {
        $this->translator = $translator;
        $this->isMultistoreEnabled = $isMultistoreEnabled;
        $this->zoneChoiceProvider = $zoneChoiceProvider;
    }

    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        // Without a placeholder the browser would silently preselect the first zone
        $data = $builder->getData() ?? [];
        $hasNoZone = array_key_exists('zone', $data) && null === $data['zone'];

        $builder
            ->add('name', TranslatableType::class, [
                'label' => $this->translator->trans('Country', [], 'Admin.Global'),
                'options' => [
                    'constraints' => [
                        new Length([
                            'max' => 64,
                            'maxMessage' => $this->translator->trans(
                                'This field cannot be longer than %limit% characters.',
                                ['%limit%' => 64],
                                'Admin.Notifications.Error'
                            ),
                        ]),
                        new TypedRegex([
                            'type' => 'generic_name',
                        ]),
                    ],
                ],
                'constraints' => [
                    new DefaultLanguage(),
                ],
            ])
            ->add('iso_code', TextType::class, [
                'required' => true,
                'label' => $this->translator->trans('ISO code', [], 'Admin.International.Feature'),
                'constraints' => [
                    new TypedRegex([
                        'type' => TypedRegex::TYPE_LANGUAGE_ISO_CODE,
                    ]),
                ],
            ])
            ->add('call_prefix', IntegerType::class, [
                'required' => true,
                'label' => $this->translator->trans('Call prefix', [], 'Admin.International.Feature'),
                'constraints' => [
                    new GreaterThanOrEqual(0),
                ],
            ])
            ->add('default_currency', CurrencyChoiceType::class, [
                'required' => false,
                'label' => $this->translator->trans('Default currency', [], 'Admin.International.Feature'),
                'placeholder' => $this->translator->trans('Default store currency', [], 'Admin.International.Feature'),
            ])
            ->add('zone', ChoiceType::class, [
                'required' => true,
                'label' => $this->translator->trans('Zone', [], 'Admin.Global'),
                'constraints' => [
                    new NotBlank(),
                ],
                'choices' => $this->zoneChoiceProvider->getChoices(
                    [
                        'active' => false,
                        'active_first' => false,
                    ]
                ),
                'placeholder' => $hasNoZone ? '--' : false,
            ])
            ->add('need_zip_code', SwitchType::class, [
                'required' => false,
                'label' => $this->translator->trans('Does it need a ZIP/Postal code?', [], 'Admin.International.Feature'),
            ])
            ->add('zip_code_format', TextType::class, [
                'required' => false,
                'label' => $this->translator->trans('ZIP/Postal code format', [], 'Admin.International.Feature'),
                'help' => $this->translator->trans('Indicate the format of the postal code: use L for a letter, N for a number, and C for the country\'s ISO 3166-1 alpha-2 code. For example, NNNNN for the United States, France, Poland and many other; LNNNNLLL for Argentina, etc. If you do not want PrestaShop to verify the postal code for this country, leave it blank.', [], 'Admin.International.Help'),
                'constraints' => [
                    new TypedRegex([
                        'type' => TypedRegex::TYPE_ZIP_CODE_FORMAT,
                    ]),
                ],
            ])
            ->add('address_format', AddressFormatType::class, [
                'required' => false,
                'label' => $this->translator->trans('Address format', [], 'Admin.International.Feature'),
            ])
            ->add('is_enabled', SwitchType::class, [
                'required' => false,
                'label' => $this->translator->trans('Active', [], 'Admin.Global'),
            ])
            ->add('contains_states', SwitchType::class, [
                'required' => false,
                'label' => $this->translator->trans('Contains states', [], 'Admin.International.Feature'),
            ])
            ->add('need_identification_number', SwitchType::class, [
                'required' => false,
                'label' => $this->translator->trans('Do you need a tax identification number?', [], 'Admin.International.Feature'),
            ])
            ->add('display_tax_label', SwitchType::class, [
                'required' => false,
                'label' => $this->translator->trans('Display tax label (e.g. "Tax incl.")', [], 'Admin.International.Feature'),
            ]);

        if ($this->isMultistoreEnabled) {
            $builder->add('shop_association', ShopChoiceTreeType::class, [
                'required' => false,
            ]);
        }
    }
}

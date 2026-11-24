<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\CleanHtml;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShopBundle\Form\Admin\Type\IconButtonType;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class BusinessEntityIdentifierType extends TranslatorAwareType
{
    public const FIELD_BUSINESS_IDENTIFIER_ID = 'business_identifier_id';
    public const FIELD_REMOVE = 'remove';
    public const FIELD_VALUE = 'value';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(self::FIELD_BUSINESS_IDENTIFIER_ID, HiddenType::class, [
                'constraints' => [
                    new NotBlank([
                        'message' => $this->trans('This field is invalid.', 'Admin.Notifications.Error'),
                    ]),
                    new Regex([
                        'pattern' => '/^[1-9]\d*$/',
                        'message' => $this->trans('This field is invalid.', 'Admin.Notifications.Error'),
                    ]),
                ],
            ])
            ->add(self::FIELD_VALUE, TextType::class, [
                'label' => false,
                'required' => true,
                'constraints' => [
                    new NotBlank([
                        'message' => $this->trans('This field cannot be empty.', 'Admin.Notifications.Error'),
                    ]),
                    new Length([
                        'max' => BusinessEntityIdentifierData::MAX_VALUE_LENGTH,
                        'maxMessage' => $this->trans(
                            'This field cannot be longer than %limit% characters',
                            'Admin.Notifications.Error',
                            ['%limit%' => BusinessEntityIdentifierData::MAX_VALUE_LENGTH]
                        ),
                    ]),
                    new CleanHtml([
                        'message' => $this->trans('%s is invalid.', 'Admin.Notifications.Error'),
                    ]),
                ],
            ])
            ->add(self::FIELD_REMOVE, IconButtonType::class, [
                'label' => false,
                'icon' => 'delete',
                'attr' => [
                    'class' => 'btn-link text-danger ml-2 js-business-entity-identifier-delete',
                    'aria-label' => $this->trans('Delete', 'Admin.Actions'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver->setDefault('error_bubbling', false);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Type;

use PrestaShopBundle\Form\DataTransformer\ValueToEnumTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EnumChoiceType extends AbstractType
{
    public function getParent(): string
    {
        return EnumType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'input' => 'enum',
            ])
            ->setAllowedValues('input', ['enum', 'value'])
            ->setNormalizer('input', static function (Options $options, string $value) {
                if ('enum' === $value || !$options['multiple']) {
                    return $value;
                }

                throw new InvalidOptionsException(\sprintf('The "%s" input is not supported for "multiple" choice.', $value));
            });
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ('enum' === $options['input']) {
            return;
        }

        $builder->addModelTransformer(new ValueToEnumTransformer($options['class']));
    }
}

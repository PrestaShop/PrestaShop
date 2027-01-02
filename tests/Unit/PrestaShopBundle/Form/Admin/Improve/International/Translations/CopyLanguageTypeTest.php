<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Improve\International\Translations;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Form\Admin\Improve\International\Translations\CopyLanguageType;
use PrestaShopBundle\Form\Admin\Type\LocaleChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class CopyLanguageTypeTest extends TestCase
{
    public function testFromAndToLabelsAreTranslated(): void
    {
        $translations = [
            'From' => 'Desde',
            'To' => 'Hasta',
        ];
        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnCallback(
                static function (string $id, array $parameters = [], ?string $domain = null) use ($translations): string {
                    self::assertSame('Admin.Global', $domain);
                    self::assertSame([], $parameters);

                    return $translations[$id] ?? $id;
                }
            );

        $addedFields = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder
            ->expects(self::exactly(4))
            ->method('add')
            ->willReturnCallback(function (string $child, ?string $type = null, array $options = []) use (&$addedFields, $builder): FormBuilderInterface {
                $addedFields[$child] = [
                    'type' => $type,
                    'options' => $options,
                ];

                return $builder;
            });

        $formType = new CopyLanguageType($translator, [], ['Classic' => 'classic']);
        $formType->buildForm($builder, []);

        self::assertSame(LocaleChoiceType::class, $addedFields['from_language']['type']);
        self::assertSame('Desde', $addedFields['from_language']['options']['label']);
        self::assertSame(ChoiceType::class, $addedFields['from_theme']['type']);
        self::assertFalse($addedFields['from_theme']['options']['label']);
        self::assertSame(LocaleChoiceType::class, $addedFields['to_language']['type']);
        self::assertSame('Hasta', $addedFields['to_language']['options']['label']);
        self::assertSame(ChoiceType::class, $addedFields['to_theme']['type']);
        self::assertFalse($addedFields['to_theme']['options']['label']);
    }
}

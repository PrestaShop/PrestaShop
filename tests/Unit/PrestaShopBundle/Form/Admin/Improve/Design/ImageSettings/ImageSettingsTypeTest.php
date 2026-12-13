<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings;

use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\ImageTypeChoiceProvider;
use PrestaShop\PrestaShop\Core\Image\AvifExtensionChecker;
use PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings\ImageSettingsType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

final class ImageSettingsTypeTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        $choices = $this->createStub(ImageTypeChoiceProvider::class);
        $choices->method('getProductChoices')->willReturn(['small_default' => 3, 'medium_default' => 5]);
        $type = new ImageSettingsType(new IdentityTranslator(), [], new AvifExtensionChecker(), $choices);

        return [
            new PreloadedExtension([$type], []),
            new ValidatorExtension(Validation::createValidator()),
        ];
    }

    public function testExclusionsUseProductImageTypeIds(): void
    {
        $form = $this->factory->create(ImageSettingsType::class, ['exclude-webp' => [3]]);
        $form->submit(['exclude-webp' => ['5'], 'exclude-avif' => ['3', '5']], false);

        self::assertSame([5], $form->get('exclude-webp')->getData());
        self::assertSame([3, 5], $form->get('exclude-avif')->getData());
    }

    public function testOmittingCheckboxesClearsPreviousExclusions(): void
    {
        $form = $this->factory->create(ImageSettingsType::class, ['exclude-webp' => [5]]);
        $form->submit([]);

        self::assertSame([], $form->get('exclude-webp')->getData());
        self::assertSame([], $form->get('exclude-avif')->getData());
    }

    public function testUnknownTypeIsRejected(): void
    {
        $form = $this->factory->create(ImageSettingsType::class);
        $form->submit(['exclude-avif' => ['999']], false);

        self::assertFalse($form->get('exclude-avif')->isValid());
    }
}

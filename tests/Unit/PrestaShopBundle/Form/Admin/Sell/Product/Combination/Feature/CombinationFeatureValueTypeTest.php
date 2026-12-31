<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Sell\Product\Combination\Feature;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Form\Admin\Sell\Product\Combination\Feature\CombinationFeatureValueType;
use PrestaShopBundle\Form\Admin\Type\IconButtonType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class CombinationFeatureValueTypeTest extends TestCase
{
    private const LOCALES = [
        ['id_lang' => 1, 'iso_code' => 'en', 'name' => 'English', 'active' => true],
        ['id_lang' => 2, 'iso_code' => 'fr', 'name' => 'Français', 'active' => true],
    ];

    public function testExistingRowsCanBeEditedAndDeleted(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $form = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new TranslatableType(
                $translator,
                self::LOCALES,
                self::LOCALES,
                $this->createMock(UrlGeneratorInterface::class),
                false,
                1,
                1
            ))
            ->addType(new CombinationFeatureValueType($translator, self::LOCALES))
            ->getFormFactory()
            ->create(CombinationFeatureValueType::class);

        $this->assertSame(
            ['feature_value_id', 'feature_value_name', 'is_custom', 'custom_value', 'edit', 'delete'],
            array_keys($form->all())
        );

        $editConfig = $form->get('edit')->getConfig();
        $this->assertInstanceOf(IconButtonType::class, $editConfig->getType()->getInnerType());
        $this->assertSame('edit', $editConfig->getOption('icon'));
        $this->assertStringContainsString('combination-edit-feature-value', $editConfig->getOption('attr')['class']);

        $deleteConfig = $form->get('delete')->getConfig();
        $this->assertInstanceOf(IconButtonType::class, $deleteConfig->getType()->getInnerType());
        $this->assertStringContainsString('combination-delete-feature-value', $deleteConfig->getOption('attr')['class']);
    }
}

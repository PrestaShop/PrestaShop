<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Sell\Customer;

use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\GenderByIdChoiceProvider;
use PrestaShop\PrestaShop\Core\Context\LanguageContextBuilder;
use PrestaShop\PrestaShop\Core\Context\ShopContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Form\Admin\Sell\Customer\GenderType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Integration\PrestaShopBundle\Form\FormListenerTestCase;

class GenderTypeTest extends FormListenerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        /** @var ShopContextBuilder $shopContextBuilder */
        $shopContextBuilder = self::getContainer()->get('test_shop_context_builder');
        $shopContextBuilder->setShopId(1);
        $shopContextBuilder->setShopConstraint(ShopConstraint::shop(1));

        /** @var LanguageContextBuilder $languageContextBuilder */
        $languageContextBuilder = self::getContainer()->get('test_language_context_builder');
        $languageContextBuilder->setLanguageId(1);
    }

    public function testDefaultLabelIsTranslatedWhenTranslatorIsProvided(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator
            ->expects(self::once())
            ->method('trans')
            ->with('Social title', [], 'Admin.Global')
            ->willReturn('Tratamiento');

        $resolver = new OptionsResolver();
        (new GenderType(new GenderByIdChoiceProvider(), $translator))->configureOptions($resolver);
        $options = $resolver->resolve();

        self::assertSame('Tratamiento', $options['label']);
        self::assertFalse($options['choice_translation_domain']);
        self::assertNotEmpty($options['choices']);
    }

    public function testFallsBackToUntranslatedLabelWhenTranslatorIsOmitted(): void
    {
        $resolver = new OptionsResolver();
        (new GenderType(new GenderByIdChoiceProvider()))->configureOptions($resolver);
        $options = $resolver->resolve();

        self::assertSame('Social title', $options['label']);
    }

    public function testFormFactoryAutowiresGenderType(): void
    {
        $form = $this->createForm(GenderType::class);

        self::assertSame('Social title', $form->getConfig()->getOption('label'));
        self::assertFalse($form->getConfig()->getOption('choice_translation_domain'));
    }
}

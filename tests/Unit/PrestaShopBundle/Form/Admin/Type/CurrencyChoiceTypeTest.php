<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Type;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Currency\CurrencyDataProviderInterface;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\CurrencyByIdChoiceProvider;
use PrestaShopBundle\Form\Admin\Type\CurrencyChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

class CurrencyChoiceTypeTest extends TestCase
{
    public function testDefaultLabelAndAllCurrenciesOptionAreTranslatedWhenTranslatorIsProvided(): void
    {
        $currencyDataProvider = $this->createCurrencyDataProviderMock();
        $choiceProvider = new CurrencyByIdChoiceProvider($currencyDataProvider);

        $translations = [
            'Currency' => 'Moneda',
            'All currencies' => 'Todas las monedas',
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

        $resolver = (new OptionsResolver())->setDefaults(['attr' => [], 'choices' => []]);
        (new CurrencyChoiceType($currencyDataProvider, $choiceProvider, $translator))->configureOptions($resolver);
        $options = $resolver->resolve(['add_all_currencies_option' => true]);

        self::assertSame('Moneda', $options['label']);
        self::assertSame(['Todas las monedas' => 0, 'Euro (EUR)' => 1], $options['choices']);
    }

    public function testFallsBackToUntranslatedDefaultsWhenTranslatorIsOmitted(): void
    {
        $currencyDataProvider = $this->createCurrencyDataProviderMock();
        $choiceProvider = new CurrencyByIdChoiceProvider($currencyDataProvider);

        $resolver = (new OptionsResolver())->setDefaults(['attr' => [], 'choices' => []]);
        (new CurrencyChoiceType($currencyDataProvider, $choiceProvider))->configureOptions($resolver);
        $options = $resolver->resolve(['add_all_currencies_option' => true]);

        self::assertSame('Currency', $options['label']);
        self::assertSame(['All currencies' => 0, 'Euro (EUR)' => 1], $options['choices']);
    }

    private function createCurrencyDataProviderMock(): CurrencyDataProviderInterface
    {
        $currencyDataProvider = $this->createMock(CurrencyDataProviderInterface::class);
        $currencyDataProvider
            ->method('getDefaultCurrencySymbol')
            ->willReturn('€');
        $currencyDataProvider
            ->method('getCurrencies')
            ->willReturn([
                [
                    'id_currency' => 1,
                    'name' => 'Euro',
                    'iso_code' => 'EUR',
                    'symbol' => '€',
                ],
            ]);

        return $currencyDataProvider;
    }
}

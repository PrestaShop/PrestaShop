<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Localization\Specification;

use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\Operation\Rounding;
use PrestaShop\PrestaShop\Core\Localization\CLDR\Locale;
use PrestaShop\PrestaShop\Core\Localization\CLDR\LocaleData;
use PrestaShop\PrestaShop\Core\Localization\CLDR\NumberSymbolsData;
use PrestaShop\PrestaShop\Core\Localization\Currency;
use PrestaShop\PrestaShop\Core\Localization\Number\Formatter;
use PrestaShop\PrestaShop\Core\Localization\Specification\Factory as FactorySpecification;
use PrestaShop\PrestaShop\Core\Localization\Specification\Price;

class FactoryTest extends TestCase
{
    /**
     * @var FactorySpecification
     */
    protected $factory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->factory = new FactorySpecification();
    }

    /**
     * Given a valid CLDR locale
     * Given a Max Fractions digts to display in a number's decimal
     * Given a boolean to define if we should group digits in a number's integer part
     * Then calling buildNumberSpecification() should return an NumberSpecification
     *
     * @dataProvider getNumberData
     */
    public function testBuildNumberSpecification(array $data, array $expected): void
    {
        $specification = $this->factory->buildNumberSpecification(
            $this->createLocale(
                ...$data
            ),
            3,
            true
        );
        $this->assertEquals(
            $expected,
            $specification->toArray()
        );
    }

    public function getNumberData(): array
    {
        return [
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                ],
                [
                    'positivePattern' => '#,##0.###',
                    'negativePattern' => '-#,##0.###',
                    'maxFractionDigits' => 3,
                    'minFractionDigits' => 0,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                ],
                [
                    'positivePattern' => '#,##0.###',
                    'negativePattern' => '-#,##0.###',
                    'maxFractionDigits' => 3,
                    'minFractionDigits' => 0,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
        ];
    }

    /**
     * Given a valid CLDR locale
     * Given a Max Fractions digts to display in a number's decimal
     * Given a boolean to define if we should group digits in a number's integer part
     * Then calling buildPriceSpecification() should return an NumberSpecification
     *
     * @dataProvider getPriceDataWithPrecisions
     */
    public function testBuildPriceSpecification(array $data, array $expected): void
    {
        $specification = $this->factory->buildPriceSpecification(
            $data[0],
            $this->createLocale(
                ...$data
            ),
            new Currency(
                true,
                1,
                'EUR',
                978,
                [
                    $data[0] => '€',
                ],
                2,
                [
                    $data[0] => 'Euro',
                ]
            ),
            true,
            Price::CURRENCY_DISPLAY_CODE
        );
        $this->assertEquals(
            $expected,
            $specification->toArray()
        );
        $this->assertEquals($specification->getMaxFractionDigits(), $expected['maxFractionDigits']);
    }

    /**
     * Given a valid CLDR locale
     * Given a Max Fractions digits to display in a number's decimal
     * Given a boolean to define if we should group digits in a number's integer part
     * Given an integer to specify max fraction digits
     * Then calling buildPriceSpecification() should return an NumberSpecification
     *
     * @dataProvider getPriceDataWithPrecisions
     */
    public function testBuildPriceSpecificationWithMax(array $data, array $expected): void
    {
        $maxFractionDigits = 3;
        $specification = $this->factory->buildPriceSpecification(
            $data[0],
            $this->createLocale(
                ...$data
            ),
            new Currency(
                true,
                1,
                'EUR',
                978,
                [
                    $data[0] => '€',
                ],
                2,
                [
                    $data[0] => 'Euro',
                ]
            ),
            true,
            Price::CURRENCY_DISPLAY_CODE,
            $maxFractionDigits
        );
        $expected['maxFractionDigits'] = $maxFractionDigits;
        $this->assertEquals(
            $expected,
            $specification->toArray()
        );
        $this->assertEquals($specification->getMaxFractionDigits(), $maxFractionDigits);
    }

    /**
     * Given a valid CLDR locale
     * Given a Max Fractions digits to display in a number's decimal
     * Given a boolean to define if we should group digits in a number's integer part
     * Given an integer to specify max fraction digits
     * Then calling buildPriceSpecification() should return an NumberSpecification
     *
     * @dataProvider getPriceDataWithPrecisions
     */
    public function testBuildPriceSpecificationWithPrecisionFallback(array $data, array $expected): void
    {
        $currencyPrecision = $data[4]['currencyPrecision'];
        $maxFractionDigits = $data[4]['maxFractionDigits'];
        $expectedMinFractionDigits = $data[4]['expectedMinFractionDigits'];

        $specification = $this->factory->buildPriceSpecification(
            $data[0],
            $this->createLocale(
                ...$data
            ),
            new Currency(
                true,
                1,
                'EUR',
                978,
                [
                    $data[0] => '€',
                ],
                $currencyPrecision,
                [
                    $data[0] => 'Euro',
                ]
            ),
            true,
            Price::CURRENCY_DISPLAY_CODE,
            $maxFractionDigits
        );
        $expected['maxFractionDigits'] = $maxFractionDigits;
        $expected['minFractionDigits'] = $expectedMinFractionDigits;
        self::assertEquals(
            $expected,
            $specification->toArray()
        );
        self::assertEquals($specification->getMaxFractionDigits(), $maxFractionDigits);
    }

    public function getPriceDataWithPrecisions(): array
    {
        // if maxFractionDigits < minFractionDigits, minFractionDigits = maxFractionDigits
        // see PrestaShop\PrestaShop\Core\Localization\Specification\Number
        // The dataProvider provides minFractionDigits === 2
        return [
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 6,
                        'maxFractionDigits' => 3,
                        'expectedMinFractionDigits' => 3,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 6,
                        'maxFractionDigits' => 3,
                        'expectedMinFractionDigits' => 3,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 6,
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 6,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 6,
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 6,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 1,
                        'maxFractionDigits' => 3,
                        'expectedMinFractionDigits' => 1,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => 1,
                        'maxFractionDigits' => 3,
                        'expectedMinFractionDigits' => 1,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => '4',
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 4,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => '4',
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 4,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => null,
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 2,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => null,
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 2,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'nl-NL',
                    '¤ #,##0.00;¤ -#,##0.00',
                    '#,##0%',
                    '#,##0.###',
                    [
                        'currencyPrecision' => [],
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 2,
                    ],
                ],
                [
                    'positivePattern' => '¤ #,##0.00',
                    'negativePattern' => '¤ -#,##0.00',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
            [
                [
                    'fr-FR',
                    '#,##0.00 ¤',
                    '#,##0 %',
                    '#,##0.###',
                    [
                        'currencyPrecision' => [],
                        'maxFractionDigits' => 6,
                        'expectedMinFractionDigits' => 2,
                    ],
                ],
                [
                    'positivePattern' => '#,##0.00 ¤',
                    'negativePattern' => '-#,##0.00 ¤',
                    'maxFractionDigits' => 2,
                    'minFractionDigits' => 2,
                    'groupingUsed' => true,
                    'primaryGroupSize' => 3,
                    'secondaryGroupSize' => 3,
                    'currencyCode' => 'EUR',
                    'currencySymbol' => '€',
                    'numberSymbols' => [
                        ',',
                        '.',
                        ';',
                        '%',
                        '-',
                        '+',
                        'E',
                        "\u{00d7}",
                        "\u{2030}",
                        "\u{221e}",
                        'NaN',
                    ],
                ],
            ],
        ];
    }

    /**
     * Create LocaleData
     *
     * @param string $code
     * @param string $currencyPattern
     * @param string $percentPattern
     * @param string $decimalPattern
     *
     * @return Locale
     */
    private function createLocale(
        string $code,
        string $currencyPattern,
        string $percentPattern,
        string $decimalPattern
    ): Locale {
        $localeData = new LocaleData();
        $localeData->setLocaleCode($code);
        $localeData->setDefaultNumberingSystem('latn');
        $localeData->setNumberingSystems(['native' => 'latn']);
        $localeData->setCurrencyPatterns(['latn' => $currencyPattern]);
        $localeData->setPercentPatterns(['latn' => $percentPattern]);
        $localeData->setDecimalPatterns(['latn' => $decimalPattern]);

        $symbolData = new NumberSymbolsData();
        $symbolData->setDecimal(',');
        $symbolData->setGroup('.');
        $symbolData->setList(';');
        $symbolData->setPercentSign('%');
        $symbolData->setMinusSign('-');
        $symbolData->setPlusSign('+');
        $symbolData->setExponential('E');
        $symbolData->setSuperscriptingExponent('×');
        $symbolData->setPerMille('‰');
        $symbolData->setInfinity('∞');
        $symbolData->setNan('NaN');
        $symbolData->setTimeSeparator(':');
        $localeData->setNumberSymbols(['latn' => $symbolData]);

        return new Locale($localeData);
    }

    /**
     * @dataProvider provideNumberPatternEdgeCases
     */
    public function testBuildNumberSpecificationParsesPatternBoundsAndGrouping(
        string $decimalPattern,
        int $expectedMinFractionDigits,
        bool $expectedGroupingUsed,
        int $expectedPrimaryGroupSize,
        int $expectedSecondaryGroupSize,
        string $expectedNegativePattern
    ): void {
        $specification = $this->factory->buildNumberSpecification(
            $this->createLocale('en-US', '¤#,##0.00', '#,##0%', $decimalPattern),
            3,
            true
        );

        $this->assertSame($expectedMinFractionDigits, $specification->getMinFractionDigits());
        $this->assertSame($expectedGroupingUsed, $specification->isGroupingUsed());
        $this->assertSame($expectedPrimaryGroupSize, $specification->getPrimaryGroupSize());
        $this->assertSame($expectedSecondaryGroupSize, $specification->getSecondaryGroupSize());
        $this->assertSame($expectedNegativePattern, $specification->getNegativePattern());
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: bool, 3: int, 4: int, 5: string}>
     */
    public static function provideNumberPatternEdgeCases(): array
    {
        return [
            'POSIX ungrouped decimal' => ['0.######', 0, false, 0, 0, '-0.######'],
            'integer-only grouped pattern' => ['#,##0', 0, true, 3, 3, '-#,##0'],
            'Indian secondary grouping' => ['#,##,##0.###', 0, true, 3, 2, '-#,##,##0.###'],
            'ungrouped multi-hash pattern' => ['##0.00', 2, false, 0, 0, '-##0.00'],
            'ungrouped multi-zero pattern' => ['000.00', 2, false, 0, 0, '-000.00'],
            'quoted literal prefix with dot' => ["'Rs.' #,##0.00", 2, true, 3, 3, "-'Rs.' #,##0.00"],
            'quoted literal suffix with zero' => ["#,##0.00 '0'", 2, true, 3, 3, "-#,##0.00 '0'"],
            'escaped quotes in literal prefix' => ["'it''s 0' #,##0.00", 2, true, 3, 3, "-'it''s 0' #,##0.00"],
            'trailing empty negative subpattern' => ['#,##0.00;', 2, true, 3, 3, '-#,##0.00'],
            'empty decimal pattern' => ['', 0, false, 0, 0, '-'],
            'trailing comma malformed pattern' => ['#,', 0, false, 0, 0, '-#,'],
            'double comma malformed pattern' => ['#,,##0.00', 0, false, 0, 0, '-#,,##0.00'],
        ];
    }

    /**
     * @dataProvider providePricePatternEdgeCases
     */
    public function testBuildPriceSpecificationParsesCldrCurrencyPatterns(
        string $localeCode,
        string $currencyPattern,
        int $currencyPrecision,
        int $expectedMaxFractionDigits,
        int $expectedMinFractionDigits,
        bool $expectedGroupingUsed,
        int $expectedPrimaryGroupSize,
        int $expectedSecondaryGroupSize,
        string $expectedNegativePattern
    ): void {
        $specification = $this->factory->buildPriceSpecification(
            $localeCode,
            $this->createLocale($localeCode, $currencyPattern, '#,##0%', '#,##0.###'),
            new Currency(
                true,
                1,
                'EUR',
                978,
                [$localeCode => '€'],
                $currencyPrecision,
                [$localeCode => 'Euro']
            ),
            true,
            Price::CURRENCY_DISPLAY_SYMBOL
        );

        $this->assertSame($expectedMaxFractionDigits, $specification->getMaxFractionDigits());
        $this->assertSame($expectedMinFractionDigits, $specification->getMinFractionDigits());
        $this->assertSame($expectedGroupingUsed, $specification->isGroupingUsed());
        $this->assertSame($expectedPrimaryGroupSize, $specification->getPrimaryGroupSize());
        $this->assertSame($expectedSecondaryGroupSize, $specification->getSecondaryGroupSize());
        $this->assertSame($expectedNegativePattern, $specification->getNegativePattern());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int, 3: int, 4: int, 5: bool, 6: int, 7: int, 8: string}>
     */
    public static function providePricePatternEdgeCases(): array
    {
        return [
            'French NBSP suffix currency' => ['fr-FR', "#,##0.00\u{00A0}¤", 2, 2, 2, true, 3, 3, "-#,##0.00\u{00A0}¤"],
            'compact suffix currency' => ['fr-FR', '#,##0.00¤', 2, 2, 2, true, 3, 3, '-#,##0.00¤'],
            'Indian compact suffix currency' => ['bn-IN', '#,##,##0.00¤', 2, 2, 2, true, 3, 2, '-#,##,##0.00¤'],
            'POSIX ungrouped prefix currency' => ['en-US', "¤\u{00A0}0.00", 2, 2, 2, false, 0, 0, "-¤\u{00A0}0.00"],
            'Bulgarian ungrouped suffix currency' => ['bg-BG', "0.00\u{00A0}¤", 2, 2, 2, false, 0, 0, "-0.00\u{00A0}¤"],
            'integer-only suffix currency' => ['ja-JP', "#,##0\u{00A0}¤", 0, 0, 0, true, 3, 3, "-#,##0\u{00A0}¤"],
            'Hebrew RTL currency' => ['he-IL', "\u{200F}#,##0.00\u{00A0}¤;\u{200F}-#,##0.00\u{00A0}¤", 2, 2, 2, true, 3, 3, "\u{200F}-#,##0.00\u{00A0}¤"],
            'Persian LRM currency' => ['fa-IR', "\u{200E}¤#,##0.00", 2, 2, 2, true, 3, 3, "-\u{200E}¤#,##0.00"],
            'quoted literal prefix currency' => ['en-IN', "'Rs.' #,##0.00", 2, 2, 2, true, 3, 3, "-'Rs.' #,##0.00"],
            'trailing empty negative subpattern' => ['fr-FR', '#,##0.00 ¤;', 2, 2, 2, true, 3, 3, '-#,##0.00 ¤'],
            'malformed double comma currency' => ['fr-FR', '#,,##0.00 ¤', 2, 0, 0, false, 0, 0, '-#,,##0.00 ¤'],
        ];
    }

    /**
     * End-to-end regression test verifying specifications built by Factory format cleanly
     * with Formatter across ungrouped CLDR locales, suffix patterns, and malformed patterns.
     *
     * @dataProvider provideFactoryToFormatterCases
     *
     * @param int|float|string $amount
     */
    public function testBuiltPriceSpecificationFormatsSafelyWithFormatter(
        string $localeCode,
        string $currencyPattern,
        int $currencyPrecision,
        $amount,
        string $expectedFormatted
    ): void {
        $specification = $this->factory->buildPriceSpecification(
            $localeCode,
            $this->createLocale($localeCode, $currencyPattern, '#,##0%', '#,##0.###'),
            new Currency(
                true,
                1,
                'EUR',
                978,
                [$localeCode => '€'],
                $currencyPrecision,
                [$localeCode => 'Euro']
            ),
            true,
            Price::CURRENCY_DISPLAY_SYMBOL
        );

        $formatter = new Formatter(Rounding::ROUND_HALF_UP, 'latn');

        $this->assertSame($expectedFormatted, $formatter->format($amount, $specification));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int, 3: int|float|string, 4: string}>
     */
    public static function provideFactoryToFormatterCases(): array
    {
        return [
            'French NBSP suffix rounds to 2 fraction digits' => ['fr-FR', "#,##0.00\u{00A0}¤", 2, 1234568.123456, "1.234.568,12\u{00A0}€"],
            'POSIX ungrouped prefix does not group by 5' => ['en-US', "¤\u{00A0}0.00", 2, 1234568.123, "€\u{00A0}1234568,12"],
            'Bulgarian ungrouped suffix remains ungrouped' => ['bg-BG', "0.00\u{00A0}¤", 2, 1234568.123, "1234568,12\u{00A0}€"],
            'integer-only suffix currency keeps 3-digit grouping' => ['ja-JP', "#,##0\u{00A0}¤", 0, 1234568, "1.234.568\u{00A0}€"],
            'malformed double-comma pattern does not loop infinitely' => ['fr-FR', '#,,##0.00 ¤', 2, 1234568, '#..##0,00 €'],
        ];
    }
}

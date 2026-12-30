<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Localization\Number;

use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\Operation\Rounding;
use PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException;
use PrestaShop\PrestaShop\Core\Localization\Number\Formatter;
use PrestaShop\PrestaShop\Core\Localization\Specification\Number as NumberSpecification;
use PrestaShop\PrestaShop\Core\Localization\Specification\NumberInterface as NumberSpecificationInterface;
use PrestaShop\PrestaShop\Core\Localization\Specification\NumberSymbolList;
use PrestaShop\PrestaShop\Core\Localization\Specification\Price as PriceSpecification;
use stdClass;

class FormatterTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('PS_ROUND_UP')) {
            define('PS_ROUND_UP', 0);
        }
        if (!defined('PS_ROUND_DOWN')) {
            define('PS_ROUND_DOWN', 1);
        }
        if (!defined('PS_ROUND_HALF_UP')) {
            define('PS_ROUND_HALF_UP', 2);
        }
        if (!defined('PS_ROUND_HALF_DOWN')) {
            define('PS_ROUND_HALF_DOWN', 3);
        }
        if (!defined('PS_ROUND_HALF_EVEN')) {
            define('PS_ROUND_HALF_EVEN', 4);
        }
        if (!defined('PS_ROUND_HALF_ODD')) {
            define('PS_ROUND_HALF_ODD', 5);
        }
    }

    /**
     * Given a valid number and valid number specification
     * When asking the number formatter to format the said number, following the specification rules
     * Then the expected result should be retrieved
     *
     * @param array $localeParams
     *                            The locale params
     * @param NumberSpecificationInterface $numberSpecification
     *                                                          The number specification
     * @param int|float|string $number
     *                                 The number to be formatted
     * @param string $expectedResult
     *                               The formatted number
     *
     * @dataProvider provideValidNumberFormatSpecs
     *
     * @throws LocalizationException
     */
    public function testFormat($localeParams, $numberSpecification, $number, $expectedResult)
    {
        $formatter = $this->buildFormatter($localeParams);
        $formattedNumber = $formatter->format($number, $numberSpecification);

        $this->assertSame($expectedResult, $formattedNumber);
    }

    protected function buildFormatter($localeParams)
    {
        $rounding = $localeParams['rounding'];
        $numberingSystem = $localeParams['numberingSystem'];

        return new Formatter(
            $rounding,
            $numberingSystem
        );
    }

    public function provideValidNumberFormatSpecs()
    {
        return [
            'French positive number' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList(',', ' ', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => 123456.789,
                'expected' => '123 456,789',
            ],
            'French negative number' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList(',', ' ', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => -123456.789,
                'expected' => '-123 456,789',
            ],
            'English positive number' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => 123456.789,
                'expected' => '123,456.789',
            ],
            'Too much fraction zeroes' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => '0.70000',
                'expected' => '0.7',
            ],
            'More fraction zeroes needed' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    3,
                    true,
                    3,
                    3
                ),
                'number' => '0.7',
                'expected' => '0.700',
            ],
            'Rounding needed 1' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => 1.2349,
                'expected' => '1.235',
            ],
            'Rounding needed 2' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new NumberSpecification(
                    '#,##0.###',
                    '-#,##0.###',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    3,
                    0,
                    true,
                    3,
                    3
                ),
                'number' => 1.2344,
                'expected' => '1.234',
            ],
            'French positive price' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new PriceSpecification(
                    '#,##0.## ¤',
                    '-#,##0.## ¤',
                    ['latn' => new NumberSymbolList(',', ' ', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    2,
                    2,
                    true,
                    3,
                    3,
                    'symbol',
                    '€',
                    'EUR'
                ),
                'number' => 123456.789,
                'expected' => '123 456,79 €',
            ],
            'French negative price' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new PriceSpecification(
                    '#,##0.## ¤',
                    '-#,##0.## ¤',
                    ['latn' => new NumberSymbolList(',', ' ', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    2,
                    2,
                    true,
                    3,
                    3,
                    'symbol',
                    '€',
                    'EUR'
                ),
                'number' => -123456.781,
                'expected' => '-123 456,78 €',
            ],
            'USA negative price' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new PriceSpecification(
                    '¤ #,##0.##',
                    '-¤ #,##0.##',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    2,
                    2,
                    true,
                    3,
                    3,
                    'symbol',
                    '$',
                    'USD'
                ),
                'number' => -123456.789,
                'expected' => '-$ 123,456.79',
            ],
            'USA positive price with ISO code' => [
                'localeParams' => [
                    'rounding' => Rounding::ROUND_HALF_UP,
                    'numberingSystem' => 'latn', // Occidental numbering system
                ],
                'numberSpecification' => new PriceSpecification(
                    '¤ #,##0.##',
                    '-¤ #,##0.##',
                    ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')],
                    2,
                    2,
                    true,
                    3,
                    3,
                    'code',
                    '$',
                    'USD'
                ),
                'number' => 123456.781,
                'expected' => 'USD 123,456.78',
            ],
        ];
    }

    /**
     * @dataProvider provideExtendedCldrPatterns
     *
     * @param int|float|string $number
     */
    public function testFormatHandlesExtendedCldrPatterns(
        NumberSpecificationInterface $specification,
        $number,
        string $expected
    ): void {
        $formatter = new Formatter(Rounding::ROUND_HALF_UP, 'latn');

        $this->assertSame($expected, $formatter->format($number, $specification));
    }

    /**
     * @return array<string, array{0: NumberSpecificationInterface, 1: int|float|string, 2: string}>
     */
    public static function provideExtendedCldrPatterns(): array
    {
        $enSymbols = ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')];

        return [
            'double-hash ungrouped pattern' => [
                new NumberSpecification('##0.00', '-##0.00', $enSymbols, 2, 2, false, 0, 0),
                1234.56,
                '1234.56',
            ],
            'double-hash grouped pattern' => [
                new NumberSpecification('##,##0.00', '-##,##0.00', $enSymbols, 2, 2, true, 3, 3),
                1234.56,
                '1,234.56',
            ],
            'multi-zero ungrouped pattern' => [
                new NumberSpecification('000.00', '-000.00', $enSymbols, 2, 2, false, 0, 0),
                42.5,
                '42.50',
            ],
            'multi-zero grouped pattern' => [
                new NumberSpecification('000,000.00', '-000,000.00', $enSymbols, 2, 2, true, 3, 3),
                1234.5,
                '1,234.50',
            ],
            'POSIX ungrouped decimal' => [
                new NumberSpecification('0.######', '-0.######', $enSymbols, 3, 0, false, 0, 0),
                1234568.12345,
                '1234568.123',
            ],
            'POSIX ungrouped price' => [
                new PriceSpecification("¤\u{00A0}0.00", "-¤\u{00A0}0.00", $enSymbols, 2, 2, false, 0, 0, 'symbol', '$', 'USD'),
                1234568.123,
                "$\u{00A0}1234568.12",
            ],
            'integer-only price pattern' => [
                new PriceSpecification("#,##0\u{00A0}¤", "-#,##0\u{00A0}¤", $enSymbols, 0, 0, true, 3, 3, 'symbol', '¥', 'JPY'),
                1234568,
                "1,234,568\u{00A0}¥",
            ],
            'quoted zero in prefix literal' => [
                new NumberSpecification("'0' #,##0.00", "-'0' #,##0.00", $enSymbols, 2, 2, true, 3, 3),
                1234.56,
                "'0' 1,234.56",
            ],
            'escaped quotes with zero in prefix literal' => [
                new NumberSpecification("'it''s 0' #,##0.00", "-'it''s 0' #,##0.00", $enSymbols, 2, 2, true, 3, 3),
                1234.56,
                "'it''s 0' 1,234.56",
            ],
            'quoted zero in suffix literal' => [
                new NumberSpecification("#,##0.00 '0'", "-#,##0.00 '0'", $enSymbols, 2, 2, true, 3, 3),
                1234.56,
                "1,234.56 '0'",
            ],
            'currency symbol with dollar sign' => [
                new PriceSpecification('¤ #,##0.00', '-¤ #,##0.00', $enSymbols, 2, 2, true, 3, 3, 'symbol', 'US$', 'USD'),
                1234.56,
                'US$ 1,234.56',
            ],
        ];
    }

    /**
     * Defense-in-depth: custom NumberInterface implementations returning non-positive group sizes
     * must never trigger an infinite loop or corrupt grouping output.
     *
     * @dataProvider provideNonPositiveGroupSizes
     */
    public function testFormatGuardsAgainstNonPositiveGroupSizes(int $primaryGroupSize, int $secondaryGroupSize): void
    {
        $spec = $this->createMock(NumberSpecificationInterface::class);
        $spec->method('getPositivePattern')->willReturn('#,##0.00');
        $spec->method('getNegativePattern')->willReturn('-#,##0.00');
        $spec->method('getSymbolsByNumberingSystem')->willReturn(
            new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')
        );
        $spec->method('getMaxFractionDigits')->willReturn(2);
        $spec->method('getMinFractionDigits')->willReturn(2);
        $spec->method('isGroupingUsed')->willReturn(true);
        $spec->method('getPrimaryGroupSize')->willReturn($primaryGroupSize);
        $spec->method('getSecondaryGroupSize')->willReturn($secondaryGroupSize);

        $formatter = new Formatter(Rounding::ROUND_HALF_UP, 'latn');

        $this->assertSame('123456.78', $formatter->format(123456.78, $spec));
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function provideNonPositiveGroupSizes(): array
    {
        return [
            'zero primary group size' => [0, 3],
            'negative primary group size' => [-2, 3],
            'zero secondary group size' => [3, 0],
            'negative secondary group size' => [3, -1],
            'both zero group sizes' => [0, 0],
        ];
    }

    public function testFormatPreservesFractionZeroesWhenCustomSpecMinExceedsMax(): void
    {
        $spec = $this->createMock(NumberSpecificationInterface::class);
        $spec->method('getPositivePattern')->willReturn('#,##0.00');
        $spec->method('getNegativePattern')->willReturn('-#,##0.00');
        $spec->method('getSymbolsByNumberingSystem')->willReturn(
            new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')
        );
        $spec->method('getMaxFractionDigits')->willReturn(2);
        $spec->method('getMinFractionDigits')->willReturn(3);
        $spec->method('isGroupingUsed')->willReturn(true);
        $spec->method('getPrimaryGroupSize')->willReturn(3);
        $spec->method('getSecondaryGroupSize')->willReturn(3);

        $formatter = new Formatter(Rounding::ROUND_HALF_UP, 'latn');

        $this->assertSame('1.50', $formatter->format('1.50', $spec));
    }

    /**
     * @dataProvider provideInvalidNumberInputs
     *
     * @param mixed $invalidNumber
     */
    public function testFormatRejectsInvalidNumberInputs($invalidNumber): void
    {
        $enSymbols = ['latn' => new NumberSymbolList('.', ',', ';', '%', '-', '+', 'E', '^', '‰', '∞', 'NaN')];
        $spec = new NumberSpecification('#,##0.00', '-#,##0.00', $enSymbols, 2, 2, true, 3, 3);
        $formatter = new Formatter(Rounding::ROUND_HALF_UP, 'latn');

        $this->expectException(LocalizationException::class);
        $formatter->format($invalidNumber, $spec);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function provideInvalidNumberInputs(): array
    {
        return [
            'non-numeric string' => ['not-a-number'],
            'empty string' => [''],
            'positive infinity' => [INF],
            'negative infinity' => [-INF],
            'NaN' => [NAN],
            'array' => [[]],
            'object' => [new stdClass()],
            'null' => [null],
            'boolean' => [true],
        ];
    }
}

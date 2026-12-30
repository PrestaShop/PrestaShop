<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Localization\Specification;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException;
use PrestaShop\PrestaShop\Core\Localization\Specification\Number as NumberSpecification;
use PrestaShop\PrestaShop\Core\Localization\Specification\NumberSymbolList;

class NumberTest extends TestCase
{
    /**
     * @var NumberSpecification
     */
    protected $latinNumberSpec;

    /**
     * @var NumberSymbolList
     */
    protected $latinSymbolList;

    /**
     * @var NumberSymbolList
     */
    protected $arabSymbolList;

    protected function setUp(): void
    {
        $this->latinSymbolList = $this->getMockBuilder(NumberSymbolList::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->arabSymbolList = $this->getMockBuilder(NumberSymbolList::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->latinNumberSpec = new NumberSpecification(
            '',
            '',
            ['latin' => $this->latinSymbolList, 'arab' => $this->arabSymbolList],
            3,
            0,
            true,
            3,
            3
        );
    }

    /**
     * Given a valid Number specification
     * When adding several symbols lists
     * Then calling getAllSymbols() should return an array of available symbols lists, indexed by numbering system
     *
     * (also tests addSymbols() at the same time)
     */
    public function testGetAllSymbolsReturnsAListOfSymbols()
    {
        $this->assertSame(
            [
                'latin' => $this->latinSymbolList,
                'arab' => $this->arabSymbolList,
            ],
            $this->latinNumberSpec->getAllSymbols()
        );
    }

    /**
     * Given a valid Number specification
     * When asking it a symbols list for a given numbering system
     * Then the good list should be retrieved
     */
    public function testGetSymbolsByNumberingSystem()
    {
        /* @noinspection PhpUnhandledExceptionInspection */
        $this->assertSame(
            $this->latinSymbolList,
            $this->latinNumberSpec->getSymbolsByNumberingSystem('latin')
        );
        /* @noinspection end */
    }

    /**
     * Given a valid Number specification
     * When asking it a symbols list for a given INVALID numbering system
     * Then an exception souhd be raised
     */
    public function testGetSymbolsByNumberingSystemWithInvalidParameter()
    {
        $this->expectException(LocalizationException::class);

        $this->latinNumberSpec->getSymbolsByNumberingSystem('foobar');
    }

    /**
     * @dataProvider provideInvalidBounds
     */
    public function testInvalidBoundsThrowLocalizationException(
        int $maxFractionDigits,
        int $minFractionDigits,
        bool $groupingUsed,
        int $primaryGroupSize,
        int $secondaryGroupSize
    ): void {
        $this->expectException(LocalizationException::class);

        new NumberSpecification(
            '#,##0.###',
            '-#,##0.###',
            ['latin' => $this->latinSymbolList],
            $maxFractionDigits,
            $minFractionDigits,
            $groupingUsed,
            $primaryGroupSize,
            $secondaryGroupSize
        );
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: bool, 3: int, 4: int}>
     */
    public static function provideInvalidBounds(): array
    {
        return [
            'negative maxFractionDigits' => [-1, 0, false, 0, 0],
            'negative maxFractionDigits with positive min' => [-1, 2, false, 0, 0],
            'negative minFractionDigits' => [2, -1, false, 0, 0],
            'negative primaryGroupSize when ungrouped' => [2, 0, false, -1, 0],
            'negative secondaryGroupSize when ungrouped' => [2, 0, false, 0, -1],
            'zero primaryGroupSize when grouped' => [2, 0, true, 0, 3],
            'negative primaryGroupSize when grouped' => [2, 0, true, -2, 3],
            'zero secondaryGroupSize when grouped' => [2, 0, true, 3, 0],
            'negative secondaryGroupSize when grouped' => [2, 0, true, 3, -1],
        ];
    }

    public function testZeroGroupSizesAreAllowedWhenGroupingIsDisabled(): void
    {
        $spec = new NumberSpecification(
            '0.######',
            '-0.######',
            ['latin' => $this->latinSymbolList],
            6,
            0,
            false,
            0,
            0
        );

        $this->assertFalse($spec->isGroupingUsed());
        $this->assertSame(0, $spec->getPrimaryGroupSize());
        $this->assertSame(0, $spec->getSecondaryGroupSize());
    }

    public function testMinFractionDigitsIsClampedToMaxFractionDigits(): void
    {
        $spec = new NumberSpecification(
            '#,##0.00',
            '-#,##0.00',
            ['latin' => $this->latinSymbolList],
            2,
            5,
            true,
            3,
            3
        );

        $this->assertSame(2, $spec->getMaxFractionDigits());
        $this->assertSame(2, $spec->getMinFractionDigits());
    }
}

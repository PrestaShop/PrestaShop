<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Product\Search;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Product\Search\AllowedProductsPerPage;

class AllowedProductsPerPageTest extends TestCase
{
    /**
     * @dataProvider provideLists
     *
     * @param int[] $expectedValues
     */
    public function testFromList(string $list, int $defaultProductsPerPage, array $expectedValues, bool $expectedUnlimited): void
    {
        $allowedProductsPerPage = AllowedProductsPerPage::fromList($list, $defaultProductsPerPage);

        self::assertSame($expectedValues, $allowedProductsPerPage->getValues());
        self::assertSame($expectedUnlimited, $allowedProductsPerPage->isUnlimited());
        self::assertSame($expectedUnlimited ? [...$expectedValues, 0] : $expectedValues, $allowedProductsPerPage->getChoices());
    }

    public static function provideLists(): iterable
    {
        yield 'default list' => [AllowedProductsPerPage::DEFAULT_LIST, 12, [12, 24, 48, 96], false];
        yield 'spaces, order and duplicates' => [' 48, 12 ,24,12', 24, [12, 24, 48], false];
        yield 'default products per page is added' => ['12,24', 18, [12, 18, 24], false];
        yield '0 for no limit' => ['12,24,0', 12, [12, 24], true];
        yield '0 alone' => ['0', 12, [12], true];
        yield 'invalid items are ignored' => ['12,abc,-5,all,3.5,24', 12, [12, 24], false];
        yield 'empty list' => ['', 12, [12], false];
    }

    /**
     * @dataProvider provideLimits
     */
    public function testLimit(string $list, int $requested, int $expected): void
    {
        self::assertSame($expected, AllowedProductsPerPage::fromList($list, 12)->limit($requested));
    }

    public static function provideLimits(): iterable
    {
        yield 'above the highest value' => ['12,24,48,96', 99999, 96];
        yield 'highest value' => ['12,24,48,96', 96, 96];
        yield 'value outside the list but below the highest' => ['12,24,48,96', 10, 10];
        yield 'no limit' => ['12,24,0', 99999, 99999];
        yield 'empty list falls back to the default products per page' => ['', 500, 12];
    }

    /**
     * @dataProvider provideRequestedCounts
     */
    public function testClampAccordingToLimits(mixed $requested, string $list, int $expected): void
    {
        self::assertSame($expected, AllowedProductsPerPage::clampAccordingToLimits($requested, 12, $list));
    }

    public static function provideRequestedCounts(): iterable
    {
        yield 'allowed value' => ['24', '12,24,48,96', 24];
        yield 'above the highest value' => ['500', '12,24,48,96', 96];
        yield 'missing parameter' => [false, '12,24,48,96', 12];
        yield 'missing parameter when the limit is removed' => [false, '12,24,0', 12];
        yield 'negative' => ['-5', '12,24,48,96', 12];
        yield 'text' => ['many', '12,24,48,96', 12];
        yield 'array' => [['24'], '12,24,48,96', 12];
        yield '0 when the limit is kept' => ['0', '12,24,48,96', 12];
        yield '0 when the limit is removed' => ['0', '12,24,0', PHP_INT_MAX];
        yield 'any value when the limit is removed' => ['500', '12,24,0', 500];
    }

    public function testIsUnlimitedCount(): void
    {
        self::assertTrue(AllowedProductsPerPage::isUnlimitedCount(PHP_INT_MAX));
        self::assertFalse(AllowedProductsPerPage::isUnlimitedCount(96));
    }

    /**
     * @dataProvider provideListContents
     */
    public function testListContains(string $list, int $productsPerPage, bool $expected): void
    {
        self::assertSame($expected, AllowedProductsPerPage::listContains($list, $productsPerPage));
    }

    public static function provideListContents(): iterable
    {
        yield 'in the list' => ['12,24,48,96', 24, true];
        yield 'in the list with spaces' => ['12, 24 , 48', 24, true];
        yield 'not in the list' => ['12,24,48,96', 18, false];
        yield 'part of another value' => ['120,240', 12, false];
    }

    /**
     * @dataProvider provideValidity
     */
    public function testIsValidList(string $list, bool $expected): void
    {
        self::assertSame($expected, AllowedProductsPerPage::isValidList($list));
    }

    public static function provideValidity(): iterable
    {
        yield 'numbers' => ['12,24,48,96', true];
        yield 'spaces' => ['12, 24 , 48', true];
        yield 'single value' => ['24', true];
        yield '0 for no limit' => ['12,24,0', true];
        yield '0 alone' => ['0', true];
        yield 'empty' => ['', false];
        yield 'blank' => ['  ', false];
        yield 'trailing comma' => ['12,24,', false];
        yield 'negative' => ['-12', false];
        yield 'decimal' => ['12.5', false];
        yield 'text' => ['12,many', false];
    }
}

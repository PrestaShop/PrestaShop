<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Controller;

use CategoryController;
use Configuration;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class AllowedProductsPerPageTest extends TestCase
{
    private const CONFIGURATION_KEYS = ['PS_PRODUCTS_PER_PAGE', 'PS_PRODUCTS_PER_PAGE_ALLOWED'];

    /** @var array<string, string|false> */
    private array $savedConfiguration = [];

    protected function setUp(): void
    {
        foreach (self::CONFIGURATION_KEYS as $key) {
            $this->savedConfiguration[$key] = Configuration::get($key);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedConfiguration as $key => $value) {
            if (false === $value) {
                Configuration::deleteByName($key);
            } else {
                Configuration::updateValue($key, $value);
            }
        }
    }

    /**
     * @dataProvider provideConfiguration
     *
     * @param int[] $expectedValues
     */
    public function testAllowedProductsPerPage(int $productsPerPage, ?string $allowedList, array $expectedValues, int $expectedLimitOf500): void
    {
        Configuration::updateValue('PS_PRODUCTS_PER_PAGE', $productsPerPage);
        if (null === $allowedList) {
            Configuration::deleteByName('PS_PRODUCTS_PER_PAGE_ALLOWED');
        } else {
            Configuration::updateValue('PS_PRODUCTS_PER_PAGE_ALLOWED', $allowedList);
        }

        $controller = (new ReflectionClass(CategoryController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(CategoryController::class, 'getAllowedProductsPerPage');
        $allowedProductsPerPage = $method->invoke($controller);

        self::assertSame($expectedValues, $allowedProductsPerPage->getValues());
        self::assertSame($expectedLimitOf500, $allowedProductsPerPage->limit(500));
    }

    public static function provideConfiguration(): iterable
    {
        yield 'configured list' => [12, '10,20,30', [10, 12, 20, 30], 30];
        yield 'missing configuration falls back to the default list' => [12, null, [12, 24, 48, 96], 96];
        yield 'products per page above the list' => [50, '10,20,30', [10, 20, 30, 50], 50];
        yield '0 removes the limit' => [12, '12,24,0', [12, 24], 500];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Configure\ShopParameters\ProductPreferences;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Product\PaginationConfiguration;
use PrestaShopBundle\Form\Admin\Configure\ShopParameters\ProductPreferences\PaginationFormDataProvider;
use Symfony\Contracts\Translation\TranslatorInterface;

class PaginationFormDataProviderTest extends TestCase
{
    private const DEFAULT_NOT_ALLOWED_ERROR = 'The default number of products per page must be included in the list of allowed values.';

    /**
     * @dataProvider provideData
     *
     * @param string[] $expectedErrorKeys
     */
    public function testSetData(mixed $productsPerPage, mixed $allowedProductsPerPage, array $expectedErrorKeys): void
    {
        $configuration = $this->createMock(PaginationConfiguration::class);
        $configuration
            ->expects([] === $expectedErrorKeys ? self::once() : self::never())
            ->method('updateConfiguration')
            ->willReturn([]);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $errors = (new PaginationFormDataProvider($configuration, $translator))->setData([
            'products_per_page' => $productsPerPage,
            'allowed_products_per_page' => $allowedProductsPerPage,
        ]);

        self::assertSame($expectedErrorKeys, array_column($errors, 'key'));
    }

    public static function provideData(): iterable
    {
        yield 'default in the list' => [24, '12,24,48,96', []];
        yield 'default in the list with spaces' => [24, '12, 24 , 48', []];
        yield 'default in the list with no limit' => [12, '12,24,0', []];
        yield 'default not in the list' => [18, '12,24,48,96', [self::DEFAULT_NOT_ALLOWED_ERROR]];
        yield 'default only part of an allowed value' => [12, '120,240', [self::DEFAULT_NOT_ALLOWED_ERROR]];
        yield 'invalid list' => [12, '12,many', ['The %s field is invalid.']];
        yield 'missing list' => [12, null, ['The %s field is invalid.']];
        yield 'invalid default' => [0, '12,24', ['The %s field is invalid. Please enter a positive integer.']];
    }
}

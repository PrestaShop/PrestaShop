<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Controller;

use ArrayAccess;
use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProductControllerCore;

class ProductControllerTest extends TestCase
{
    #[DataProvider('offerValidityProvider')]
    public function testOfferValidityDates(?array $specificPrice, array $expected, bool $hasDiscount = true): void
    {
        $now = new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('Europe/Paris'));
        $product = new ArrayObject(['has_discount' => $hasDiscount, 'specific_prices' => $specificPrice]);

        $this->assertSame($expected, (new TestProductController())->getOfferValidityDates($product, 7, $now));
    }

    public static function offerValidityProvider(): iterable
    {
        $window = ['from' => '2026-01-01 00:00:00', 'to' => '2026-07-01 00:00:00', 'from_quantity' => '1'];
        $start = ['validFrom' => '2026-01-01T00:00:00+01:00'];
        $end = ['priceValidUntil' => '2026-07-01T00:00:00+02:00'];
        $zero = '0000-00-00 00:00:00';

        yield 'regular price' => [null, [], false];
        yield 'rule without a discount' => [$window, [], false];
        yield 'no specific price' => [null, []];
        yield 'all groups' => [['id_group' => '0'] + $window, $start + $end];
        yield 'configured visitors group' => [['id_group' => '7'] + $window, $start + $end];
        yield 'visitors group with open end' => [['id_group' => 7, 'to' => $zero] + $window, $start];
        yield 'limited to a customer group' => [['id_group' => '3'] + $window, []];
        yield 'customer restriction overrides visitors group' => [['id_group' => 7, 'id_customer' => 8] + $window, []];
        yield 'unlimited reduction' => [['from' => $zero, 'to' => $zero], []];
        yield 'bounded sale across DST' => [$window, $start + $end];
        yield 'open end' => [['to' => $zero] + $window, $start];
        yield 'open start' => [['from' => $zero] + $window, $end];
        yield 'invalid calendar day' => [['from' => '2026-02-30 12:00:00'] + $window, []];
        yield 'invalid date' => [['to' => 'invalid'] + $window, []];
        yield 'invalid time' => [['to' => '2026-07-01 25:00:00'] + $window, []];
        yield 'future' => [['from' => '2026-06-02 00:00:00'] + $window, []];
        yield 'expired' => [['to' => '2026-05-31 23:59:59'] + $window, []];
        yield 'quantity tier' => [['from_quantity' => '3'] + $window, []];
        yield 'private cart' => [['id_cart' => '1'] + $window, []];
        yield 'specific customer' => [['id_customer' => '1'] + $window, []];
    }

    /**
     * @dataProvider productFeaturesProvider
     */
    public function testItAddsProductFeaturesToStructuredData(array $features, array $expectedAdditionalProperties): void
    {
        // Add the supplied product features to an otherwise empty product schema
        $structuredProductData = ['@type' => 'Product'];
        (new TestProductController())->addProductFeaturesToStructuredData($structuredProductData, $features);

        // Verify that only complete normalized properties were added
        if (empty($expectedAdditionalProperties)) {
            $this->assertArrayNotHasKey('additionalProperty', $structuredProductData);

            return;
        }

        $this->assertSame($expectedAdditionalProperties, $structuredProductData['additionalProperty']);
    }

    public function testItAppendsProductFeaturesToExistingAdditionalProperties(): void
    {
        // Prepare a product schema that was already enriched by another source
        $structuredProductData = [
            '@type' => 'Product',
            'additionalProperty' => [
                [
                    '@type' => 'PropertyValue',
                    'name' => 'Existing property',
                    'value' => 'Existing value',
                ],
            ],
        ];

        // Add another product feature without replacing the existing property
        (new TestProductController())->addProductFeaturesToStructuredData($structuredProductData, [
            ['name' => 'Material', 'value' => 'Granite'],
        ]);

        $this->assertSame([
            [
                '@type' => 'PropertyValue',
                'name' => 'Existing property',
                'value' => 'Existing value',
            ],
            [
                '@type' => 'PropertyValue',
                'name' => 'Material',
                'value' => 'Granite',
            ],
        ], $structuredProductData['additionalProperty']);
    }

    public static function productFeaturesProvider(): iterable
    {
        yield 'no features' => [
            [],
            [],
        ];

        yield 'complete feature' => [
            [['name' => 'Material', 'value' => 'Granite']],
            [[
                '@type' => 'PropertyValue',
                'name' => 'Material',
                'value' => 'Granite',
            ]],
        ];

        yield 'surrounding whitespace' => [
            [['name' => '  Material  ', 'value' => '  Granite  ']],
            [[
                '@type' => 'PropertyValue',
                'name' => 'Material',
                'value' => 'Granite',
            ]],
        ];

        yield 'grouped multiline values' => [
            [['name' => 'Installation method', 'value' => "Top\r\nBottom\nFlush"]],
            [[
                '@type' => 'PropertyValue',
                'name' => 'Installation method',
                'value' => 'Top, Bottom, Flush',
            ]],
        ];

        yield 'numeric strings' => [
            [['name' => 123, 'value' => 600]],
            [[
                '@type' => 'PropertyValue',
                'name' => '123',
                'value' => '600',
            ]],
        ];

        yield 'missing name' => [
            [['value' => 'Granite']],
            [],
        ];

        yield 'missing value' => [
            [['name' => 'Material']],
            [],
        ];

        yield 'null values' => [
            [['name' => null, 'value' => null]],
            [],
        ];

        yield 'empty strings' => [
            [['name' => '', 'value' => '']],
            [],
        ];

        yield 'whitespace only strings' => [
            [['name' => '  ', 'value' => " \r\n "]],
            [],
        ];

        yield 'false values' => [
            [
                ['name' => false, 'value' => 'Value'],
                ['name' => 'Name', 'value' => false],
            ],
            [],
        ];

        yield 'zero values' => [
            [
                ['name' => 'Numeric zero', 'value' => 0],
                ['name' => 'String zero', 'value' => '0'],
            ],
            [
                [
                    '@type' => 'PropertyValue',
                    'name' => 'Numeric zero',
                    'value' => '0',
                ],
                [
                    '@type' => 'PropertyValue',
                    'name' => 'String zero',
                    'value' => '0',
                ],
            ],
        ];

        yield 'mixed complete and incomplete features' => [
            [
                ['name' => '', 'value' => 'Ignored'],
                ['name' => 'Material', 'value' => 'Granite'],
                ['name' => 'Ignored', 'value' => null],
                ['name' => 'Minimum cabinet width', 'value' => '600 mm'],
            ],
            [
                [
                    '@type' => 'PropertyValue',
                    'name' => 'Material',
                    'value' => 'Granite',
                ],
                [
                    '@type' => 'PropertyValue',
                    'name' => 'Minimum cabinet width',
                    'value' => '600 mm',
                ],
            ],
        ];
    }
}

class TestProductController extends ProductControllerCore
{
    public function getOfferValidityDates(array|ArrayAccess $product, int $visitorGroupId, DateTimeImmutable $now): array
    {
        return parent::getOfferValidityDates($product, $visitorGroupId, $now);
    }

    public function __construct()
    {
    }

    /**
     * Adds product features to structured data for testing.
     *
     * @param array $structuredProductData
     * @param array $features
     */
    public function addProductFeaturesToStructuredData(array &$structuredProductData, array $features): void
    {
        parent::addProductFeaturesToStructuredData($structuredProductData, $features);
    }
}

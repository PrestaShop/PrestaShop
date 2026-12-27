<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\ImageSettings\ValueObject;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject\ProductImageFormatExclusions;

final class ProductImageFormatExclusionsTest extends TestCase
{
    public function testConfigurationRoundTrip(): void
    {
        $settings = new ProductImageFormatExclusions([1, 3], [2, 3]);
        $restored = ProductImageFormatExclusions::fromConfiguration($settings->toConfiguration());

        self::assertEquals($settings, $restored);
        self::assertSame(['jpg'], $restored->filter(['jpg', 'webp'], 1));
        self::assertSame(['jpg', 'webp'], $restored->filter(['jpg', 'webp'], 2));
        self::assertSame(['jpg'], $restored->filter(['jpg'], 3));
    }

    public function testUnexpectedConfigurationDoesNotExcludeFormats(): void
    {
        foreach (['', 'broken', '{"webp":true,"avif":[null]}'] as $value) {
            $settings = ProductImageFormatExclusions::fromConfiguration($value);
            self::assertSame(['jpg', 'webp', 'avif'], $settings->filter(['jpg', 'webp', 'avif'], 1));
        }
    }
}

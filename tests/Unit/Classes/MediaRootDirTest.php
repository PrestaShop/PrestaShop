<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use Media;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class MediaRootDirTest extends TestCase
{
    /**
     * @dataProvider \Tests\Unit\Adapter\Assets\AssetUrlGeneratorTraitTest::uriFromPathProvider
     */
    public function testReplaceRootDirByBaseUri(string $rootDir, string $baseUri, string $path, string $expected): void
    {
        $method = new ReflectionMethod(Media::class, 'replaceRootDirByBaseUri');
        $method->setAccessible(true);

        self::assertSame($expected, $method->invoke(null, $path, $rootDir, $baseUri));
    }
}

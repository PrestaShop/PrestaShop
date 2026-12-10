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
     * @dataProvider rootDirProvider
     */
    public function testReplaceRootDirByBaseUri(string $path, string $rootDir, string $baseUri, string $expected): void
    {
        $method = new ReflectionMethod(Media::class, 'replaceRootDirByBaseUri');
        $method->setAccessible(true);

        self::assertSame($expected, $method->invoke(null, $path, $rootDir, $baseUri));
    }

    public static function rootDirProvider(): iterable
    {
        yield 'short root dir also present in the file name' => ['/app/modules/foo/views/js/app.js', '/app', '/', '/modules/foo/views/js/app.js'];
        yield 'short root dir with a base uri' => ['/app/modules/foo/views/js/app.js', '/app', '/shop/', '/shop/modules/foo/views/js/app.js'];
        yield 'regular root dir' => ['/var/www/html/themes/classic/assets/js/theme.js', '/var/www/html', '/', '/themes/classic/assets/js/theme.js'];
        yield 'uri is left untouched' => ['/modules/foo/views/js/app.js', '/app', '/', '/modules/foo/views/js/app.js'];
        yield 'path outside of the root dir' => ['/application/modules/foo/views/js/app.js', '/app', '/', '/application/modules/foo/views/js/app.js'];
    }
}

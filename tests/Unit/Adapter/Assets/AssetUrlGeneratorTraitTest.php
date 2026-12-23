<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Assets;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Assets\AssetUrlGeneratorTrait;
use PrestaShop\PrestaShop\Adapter\Configuration;

final class AssetUrlGeneratorTraitTest extends TestCase
{
    /**
     * @dataProvider uriFromPathProvider
     */
    public function testGetUriFromPath(string $rootDir, string $baseUri, string $fullPath, string $expectedUri): void
    {
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturnMap([
            ['_PS_ROOT_DIR_', null, null, $rootDir],
            ['__PS_BASE_URI__', null, null, $baseUri],
        ]);

        $generator = new class($configuration) {
            use AssetUrlGeneratorTrait;

            /** @var Configuration */
            private $configuration;

            public function __construct(Configuration $configuration)
            {
                $this->configuration = $configuration;
            }

            public function uriFromPath(string $fullPath): string
            {
                return $this->getUriFromPath($fullPath);
            }
        };

        self::assertSame($expectedUri, $generator->uriFromPath($fullPath));
    }

    /**
     * Shared with MediaRootDirTest: Media::replaceRootDirByBaseUri() and getUriFromPath() must behave the same.
     */
    public static function uriFromPathProvider(): iterable
    {
        yield 'short root dir also present in the file name' => ['/app', '/', '/app/modules/foo/views/js/app.js', '/modules/foo/views/js/app.js'];
        yield 'short root dir also present in a folder name' => ['/app', '/', '/app/themes/app/assets/css/theme.css', '/themes/app/assets/css/theme.css'];
        yield 'short root dir with a base uri' => ['/app', '/shop/', '/app/modules/foo/views/js/app.js', '/shop/modules/foo/views/js/app.js'];
        yield 'regular root dir' => ['/var/www/html', '/', '/var/www/html/themes/classic/assets/js/theme.js', '/themes/classic/assets/js/theme.js'];
        yield 'root dir with a trailing slash' => ['/app/', '/', '/app/modules/foo/views/js/app.js', '/modules/foo/views/js/app.js'];
        yield 'path outside of the root dir' => ['/app', '/', '/application/modules/foo/views/js/app.js', '/application/modules/foo/views/js/app.js'];
        // This test file is used as the asset, since the missing separator is only supported for an existing file
        yield 'missing separator after the root dir' => [dirname(__DIR__), '/', dirname(__DIR__) . 'Assets/' . basename(__FILE__), '/Assets/' . basename(__FILE__)];
        yield 'missing separator after the root dir with a base uri' => [dirname(__DIR__), '/shop/', dirname(__DIR__) . 'Assets/' . basename(__FILE__), '/shop/Assets/' . basename(__FILE__)];
        yield 'missing separator after the root dir and missing file' => [dirname(__DIR__), '/', dirname(__DIR__) . 'Assets/missing.js', dirname(__DIR__) . 'Assets/missing.js'];
        yield 'uri is left untouched' => ['/app', '/', '/modules/foo/views/js/app.js', '/modules/foo/views/js/app.js'];
        yield 'uri with a base uri is left untouched' => ['/app', '/shop/', '/shop/modules/foo/views/js/app.js', '/shop/modules/foo/views/js/app.js'];
        yield 'filesystem root as root dir' => ['/', '/', '/themes/classic/assets/css/theme.css', '/themes/classic/assets/css/theme.css'];
        yield 'filesystem root as root dir with a base uri' => ['/', '/shop/', '/themes/classic/assets/css/theme.css', '/shop/themes/classic/assets/css/theme.css'];
        yield 'filesystem root as root dir with a uri including the base uri' => ['/', '/shop/', '/shop/modules/foo/views/js/app.js', '/shop/modules/foo/views/js/app.js'];
    }
}

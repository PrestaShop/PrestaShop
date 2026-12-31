<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Cache;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\CombineCompressCacheConfiguration;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\Tools;
use Symfony\Component\Filesystem\Filesystem;

class CombineCompressCacheConfigurationTest extends TestCase
{
    public function testEachAssetTypeIncreasesItsOwnCacheVersion(): void
    {
        $values = [
            'PS_CSS_THEME_CACHE' => false,
            'PS_JS_THEME_CACHE' => false,
            'PS_CCCCSS_VERSION' => 5,
            'PS_CCCJS_VERSION' => 12,
        ];
        $configuration = $this->createMock(Configuration::class);
        $configuration->method('get')->willReturnCallback(
            static function (string $key) use (&$values) {
                return $values[$key] ?? null;
            }
        );
        $configuration->method('set')->willReturnCallback(
            static function (string $key, $value) use (&$values, $configuration) {
                $values[$key] = $value;

                return $configuration;
            }
        );
        $tools = $this->createMock(Tools::class);
        $tools->method('generateHtaccess')->willReturn(true);

        $cacheConfiguration = new CombineCompressCacheConfiguration(
            $configuration,
            $this->createMock(Filesystem::class),
            $tools,
            '/themes',
            'hummingbird'
        );
        $errors = $cacheConfiguration->updateConfiguration([
            'smart_cache_css' => true,
            'smart_cache_js' => true,
            'apache_optimization' => false,
        ]);

        $this->assertSame([], $errors);
        $this->assertSame(6, $values['PS_CCCCSS_VERSION']);
        $this->assertSame(13, $values['PS_CCCJS_VERSION']);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Addon\Theme;

use Employee;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Addon\Module\ModuleManagerBuilder;
use PrestaShop\PrestaShop\Core\Addon\Theme\Theme;
use PrestaShop\PrestaShop\Core\Addon\Theme\ThemeManager;
use PrestaShop\PrestaShop\Core\Addon\Theme\ThemeRepository;
use PrestaShop\PrestaShop\Core\Addon\Theme\ThemeValidator;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Theme\Exception\ThemeConstraintException;
use PrestaShop\PrestaShop\Core\Image\ImageTypeRepository;
use PrestaShop\PrestaShop\Core\Module\HookConfigurator;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use ReflectionProperty;
use Shop;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Resources\FakeHttpStreamWrapper;

final class ThemeManagerTest extends TestCase
{
    private string $cacheDir;

    private string $fileName;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('theme_manager_test_') . DIRECTORY_SEPARATOR;
        $this->fileName = uniqid('theme_');
        (new Filesystem())->mkdir(_PS_CACHE_DIR_);
    }

    protected function tearDown(): void
    {
        FakeHttpStreamWrapper::unregister();
        (new Filesystem())->remove([$this->cacheDir, $this->fileName . '.txt', $this->fileName . '.zip']);
    }

    public function testInstallThrowsWhenTheUrlIsNotAZipArchive(): void
    {
        $fileName = $this->fileName . '.txt';
        FakeHttpStreamWrapper::register('not an archive');

        try {
            $this->createThemeManager()->install('http://example.com/' . $fileName);
            $this->fail('A URL which is not a zip archive should not be accepted');
        } catch (ThemeConstraintException $e) {
            $this->assertSame(ThemeConstraintException::CANNOT_DOWNLOAD_FROM_URL, $e->getCode());
        }

        $this->assertSame([], FakeHttpStreamWrapper::$openedUrls);
        $this->assertFileDoesNotExist($fileName);
    }

    public function testInstallRemovesTheDownloadedArchive(): void
    {
        $fileName = $this->fileName . '.zip';
        FakeHttpStreamWrapper::register('not a valid archive');

        try {
            $this->createThemeManager()->install('http://example.com/' . $fileName);
            $this->fail('An invalid archive should not be installed');
        } catch (ThemeConstraintException $e) {
            $this->assertSame(ThemeConstraintException::INVALID_DATA, $e->getCode());
        }

        $this->assertSame(['http://example.com/' . $fileName], FakeHttpStreamWrapper::$openedUrls);
        $this->assertFileDoesNotExist($fileName);
        $this->assertSame([], glob(_PS_CACHE_DIR_ . 'sandbox' . DIRECTORY_SEPARATOR . '*' . $fileName));
    }

    /**
     * @dataProvider provideInstallMissingModules
     *
     * @param string[] $expectedInstalled
     * @param string[] $expectedEnabled
     */
    public function testEnableInstallsMissingModulesOnlyWhenAllowed(bool $installMissingModules, array $expectedInstalled, array $expectedEnabled): void
    {
        $theme = new Theme([
            'name' => 'test_theme',
            'directory' => $this->cacheDir . 'test_theme',
            'global_settings' => [
                'modules' => ['to_enable' => ['missing_module', 'disabled_module']],
                'hooks' => ['modules_to_hook' => ['displayHome' => ['missing_hooked_module', 'enabled_module']]],
            ],
        ]);
        $themeRepository = $this->createMock(ThemeRepository::class);
        $themeRepository->method('getInstanceByName')->willReturn($theme);
        $themeValidator = $this->createMock(ThemeValidator::class);
        $themeValidator->method('isValid')->willReturn(true);

        $installed = [];
        $enabled = [];
        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isOnDisk')->willReturn(true);
        $moduleManager->method('isInstalled')->willReturnCallback(
            static fn (string $name): bool => in_array($name, ['disabled_module', 'enabled_module'], true)
        );
        $moduleManager->method('isEnabled')->willReturnCallback(
            static function (string $name) use (&$installed): bool {
                return 'enabled_module' === $name || in_array($name, $installed, true);
            }
        );
        $moduleManager->method('install')->willReturnCallback(
            static function (string $name) use (&$installed): bool {
                $installed[] = $name;

                return true;
            }
        );
        $moduleManager->method('enable')->willReturnCallback(
            static function (string $name) use (&$enabled): bool {
                $enabled[] = $name;

                return true;
            }
        );

        // ThemeManager gets the module manager from this singleton
        $moduleManagerBuilder = $this->createMock(ModuleManagerBuilder::class);
        $moduleManagerBuilder->method('build')->willReturn($moduleManager);
        $builderInstance = new ReflectionProperty(ModuleManagerBuilder::class, 'instance');
        $previousBuilder = $builderInstance->getValue();
        $builderInstance->setValue(null, $moduleManagerBuilder);

        try {
            $themeManager = $this->createThemeManager($themeRepository, $themeValidator, $installMissingModules);
            $this->assertTrue($themeManager->enable('test_theme', true));
        } finally {
            $builderInstance->setValue(null, $previousBuilder);
        }

        $this->assertSame($expectedInstalled, $installed);
        $this->assertSame($expectedEnabled, $enabled);
    }

    public static function provideInstallMissingModules(): iterable
    {
        yield 'missing modules are installed' => [true, ['missing_module', 'missing_hooked_module'], ['disabled_module']];
        yield 'missing modules are left out' => [false, [], ['disabled_module']];
    }

    private function createThemeManager(
        ?ThemeRepository $themeRepository = null,
        ?ThemeValidator $themeValidator = null,
        bool $installMissingModules = true,
    ): ThemeManager {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->willReturnMap([
            ['_PS_CACHE_DIR_', null, null, $this->cacheDir],
            ['_PS_CONFIG_DIR_', null, null, $this->cacheDir],
        ]);

        return new ThemeManager(
            $this->createMock(Shop::class),
            $configuration,
            $themeValidator ?? $this->createMock(ThemeValidator::class),
            $this->createMock(TranslatorInterface::class),
            $this->createMock(Employee::class),
            new Filesystem(),
            new Finder(),
            $this->createMock(HookConfigurator::class),
            $themeRepository ?? $this->createMock(ThemeRepository::class),
            $this->createMock(ImageTypeRepository::class),
            null,
            null,
            $installMissingModules
        );
    }
}

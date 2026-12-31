<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\PDF;

use PHPUnit\Framework\TestCase;
use PrestaShop\Autoload\PrestashopAutoload;
use PrestaShop\PrestaShop\Adapter\Hook\HookInformationProvider;
use PrestaShop\PrestaShop\Adapter\PDF\TwigPdfRendererChecker;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagStateCheckerInterface;
use Symfony\Component\Filesystem\Filesystem;

class TwigPdfRendererCheckerTest extends TestCase
{
    public function testIsEnabledReturnsFalseWhenFeatureFlagIsDisabled(): void
    {
        $hookInformationProvider = $this->createMock(HookInformationProvider::class);
        $hookInformationProvider->expects($this->never())->method('getRegisteredModulesByHookName');

        $checker = new TwigPdfRendererChecker($this->createFeatureFlagStateChecker(false), $hookInformationProvider, PrestashopAutoload::getInstance());

        $this->assertFalse($checker->isEnabled());
    }

    public function testIsEnabledReturnsTrueWhenFeatureFlagIsEnabledAndNoLegacyHookIsUsed(): void
    {
        $hookInformationProvider = $this->createMock(HookInformationProvider::class);
        $hookInformationProvider->method('getRegisteredModulesByHookName')->willReturn([]);

        $checker = new TwigPdfRendererChecker($this->createFeatureFlagStateChecker(true), $hookInformationProvider, PrestashopAutoload::getInstance());

        $this->assertTrue($checker->isEnabled());
    }

    /**
     * @dataProvider provideLegacyCustomizationHooks
     */
    public function testIsEnabledReturnsFalseWhenALegacyCustomizationHookIsUsed(string $hookedName): void
    {
        $hookInformationProvider = $this->createMock(HookInformationProvider::class);
        $hookInformationProvider->method('getRegisteredModulesByHookName')
            ->willReturnCallback(static fn (string $hookName): array => $hookName === $hookedName ? [['module' => 'custompdf']] : []);

        $checker = new TwigPdfRendererChecker($this->createFeatureFlagStateChecker(true), $hookInformationProvider, PrestashopAutoload::getInstance());

        $this->assertFalse($checker->isEnabled());
    }

    /**
     * @dataProvider provideLegacyPdfClasses
     */
    public function testIsEnabledReturnsFalseWhenALegacyPdfClassIsOverridden(string $overriddenFile, string $className): void
    {
        $rootDirectory = sys_get_temp_dir() . '/' . uniqid('pdf_override_', true);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($rootDirectory . '/classes/pdf/' . $className . '.php', '<?php class ' . $className . 'Core {}');
        $filesystem->dumpFile($rootDirectory . '/' . $overriddenFile, '<?php class ' . $className . ' extends ' . $className . 'Core {}');

        try {
            $legacyAutoload = new PrestashopAutoload($rootDirectory, $rootDirectory . '/cache');
            $legacyAutoload->generateIndex();

            $hookInformationProvider = $this->createMock(HookInformationProvider::class);
            $hookInformationProvider->method('getRegisteredModulesByHookName')->willReturn([]);

            $checker = new TwigPdfRendererChecker($this->createFeatureFlagStateChecker(true), $hookInformationProvider, $legacyAutoload);

            $this->assertFalse($checker->isEnabled());
        } finally {
            $filesystem->remove($rootDirectory);
        }
    }

    public static function provideLegacyPdfClasses(): iterable
    {
        yield 'invoice template' => ['override/classes/pdf/HTMLTemplateInvoice.php', 'HTMLTemplateInvoice'];
        yield 'pdf' => ['override/classes/pdf/PDF.php', 'PDF'];
    }

    public static function provideLegacyCustomizationHooks(): iterable
    {
        yield 'custom renderer' => ['actionGetPdfRenderer'];
        yield 'custom template object' => ['actionGetPdfTemplateObject'];
    }

    private function createFeatureFlagStateChecker(bool $enabled): FeatureFlagStateCheckerInterface
    {
        $featureFlagStateChecker = $this->createMock(FeatureFlagStateCheckerInterface::class);
        $featureFlagStateChecker->method('isEnabled')
            ->with(FeatureFlagSettings::FEATURE_FLAG_PDF_TWIG_RENDERER)
            ->willReturn($enabled);

        return $featureFlagStateChecker;
    }
}

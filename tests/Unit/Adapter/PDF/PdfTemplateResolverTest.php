<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\PDF;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\PDF\PdfTemplateResolver;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShop\PrestaShop\Core\PDF\Exception\PdfException;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class PdfTemplateResolverTest extends TestCase
{
    private string $projectDir;

    private string $themeName;

    protected function setUp(): void
    {
        parent::setUp();

        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('pdf_template_resolver_', true);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->projectDir . '/src/PrestaShopBundle/Resources/views/Pdf/header.html.twig', 'core {{ title }}');
        $filesystem->dumpFile($this->projectDir . '/module/header.html.twig', 'module {{ title }}');

        $this->themeName = uniqid('pdf_theme_');
        $filesystem->dumpFile(_PS_ALL_THEMES_DIR_ . $this->themeName . '/pdf/header.html.twig', 'theme {{ title }}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->projectDir, _PS_ALL_THEMES_DIR_ . $this->themeName]);

        parent::tearDown();
    }

    public function testRenderWithoutModuleRendersCoreTemplate(): void
    {
        $resolver = $this->createResolver($this->createMock(HookDispatcherInterface::class));

        $this->assertSame('core Invoice', $resolver->render('header', ['title' => 'Invoice'], 'theme-without-pdf-templates'));
    }

    public function testRenderWithThemeOverrideRendersTheThemeTemplate(): void
    {
        $resolver = $this->createResolver($this->createMock(HookDispatcherInterface::class));

        $this->assertSame('theme Invoice', $resolver->render('header', ['title' => 'Invoice'], $this->themeName));
    }

    public function testRenderWithModuleTemplatePathRendersModuleTemplate(): void
    {
        $resolver = $this->createResolver($this->createHookDispatcher(
            'actionPdfTemplatePathModifier',
            'template_path',
            $this->projectDir . '/module/header.html.twig'
        ));

        $this->assertSame('module Invoice', $resolver->render('header', ['title' => 'Invoice'], 'theme-without-pdf-templates'));
    }

    public function testRenderWithMissingModuleTemplatePathRendersCoreTemplate(): void
    {
        $resolver = $this->createResolver($this->createHookDispatcher(
            'actionPdfTemplatePathModifier',
            'template_path',
            $this->projectDir . '/module/missing.html.twig'
        ));

        $this->assertSame('core Invoice', $resolver->render('header', ['title' => 'Invoice'], 'theme-without-pdf-templates'));
    }

    public function testRenderWithModuleVariablesRendersModifiedVariables(): void
    {
        $resolver = $this->createResolver($this->createHookDispatcher(
            'actionPdfTemplateVariablesModifier',
            'variables',
            ['title' => 'Modified']
        ));

        $this->assertSame('core Modified', $resolver->render('header', ['title' => 'Invoice'], 'theme-without-pdf-templates'));
    }

    public function testRenderWithUnknownTemplateThrows(): void
    {
        $resolver = $this->createResolver($this->createMock(HookDispatcherInterface::class));

        $this->expectException(PdfException::class);
        $resolver->render('unknown', [], 'theme-without-pdf-templates');
    }

    public function testRenderFirstExistingRendersTheFirstExistingTemplate(): void
    {
        $resolver = $this->createResolver($this->createMock(HookDispatcherInterface::class));

        $this->assertSame('core Invoice', $resolver->renderFirstExisting(['header.FR', 'header'], ['title' => 'Invoice'], 'theme-without-pdf-templates'));
    }

    private function createResolver(HookDispatcherInterface $hookDispatcher): PdfTemplateResolver
    {
        return new PdfTemplateResolver(new Environment(new ArrayLoader()), $this->projectDir, $hookDispatcher);
    }

    /**
     * Mimics a module setting $parameter of $hookName, passed by reference.
     */
    private function createHookDispatcher(string $hookName, string $parameter, mixed $value): HookDispatcherInterface
    {
        $hookDispatcher = $this->createMock(HookDispatcherInterface::class);
        $hookDispatcher->method('dispatchWithParameters')
            ->willReturnCallback(static function (string $dispatchedHookName, array $parameters) use ($hookName, $parameter, $value): void {
                if ($dispatchedHookName === $hookName) {
                    $parameters[$parameter] = $value;
                }
            });

        return $hookDispatcher;
    }
}

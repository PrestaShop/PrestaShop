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
use PrestaShop\PrestaShop\Adapter\PDF\PDFGenerator;
use PrestaShop\PrestaShop\Adapter\PDF\TwigPdfRendererChecker;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagSettings;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagStateCheckerInterface;
use PrestaShop\PrestaShop\Core\PDF\GeneratedPdf;
use PrestaShop\PrestaShop\Core\PDF\PDFRendererInterface;
use PrestaShop\PrestaShop\Core\PDF\PDFTemplateTypeProviderInterface;

class PDFGeneratorTest extends TestCase
{
    public function testGeneratePDFUsesTwigPipelineWhenFeatureFlagIsEnabled(): void
    {
        $templateTypeProvider = $this->createMock(PDFTemplateTypeProviderInterface::class);
        $templateTypeProvider->method('getPDFTemplateType')->willReturn('Invoice');

        $featureFlagStateChecker = $this->createMock(FeatureFlagStateCheckerInterface::class);
        $featureFlagStateChecker->method('isEnabled')
            ->with(FeatureFlagSettings::FEATURE_FLAG_PDF_TWIG_RENDERER)
            ->willReturn(true);

        $objects = ['object1', 'object2'];

        $pdfRenderer = $this->createMock(PDFRendererInterface::class);
        $pdfRenderer->expects($this->once())
            ->method('render')
            ->with('Invoice', $objects, true, null)
            ->willReturn(new GeneratedPdf('', 'invoice.pdf'));

        $generator = new PDFGenerator($templateTypeProvider, $this->createTwigPdfRendererChecker($featureFlagStateChecker), $pdfRenderer);
        $this->assertSame('', $generator->generatePDF($objects));
    }

    public function testGeneratePDFPassesDisplayAndFilenameToTheTwigPipeline(): void
    {
        $templateTypeProvider = $this->createMock(PDFTemplateTypeProviderInterface::class);
        $templateTypeProvider->method('getPDFTemplateType')->willReturn('Invoice');

        $featureFlagStateChecker = $this->createMock(FeatureFlagStateCheckerInterface::class);
        $featureFlagStateChecker->method('isEnabled')->willReturn(true);

        $pdfRenderer = $this->createMock(PDFRendererInterface::class);
        $pdfRenderer->expects($this->once())
            ->method('render')
            ->with('Invoice', ['object1'], false, 'custom.pdf')
            ->willReturn(new GeneratedPdf('%PDF-content%', 'custom.pdf'));

        $generator = new PDFGenerator($templateTypeProvider, $this->createTwigPdfRendererChecker($featureFlagStateChecker), $pdfRenderer);
        $this->assertSame('%PDF-content%', $generator->generatePDF(['object1'], false, 'custom.pdf'));
    }

    public function testGeneratePDFForResponseRendersWithoutDisplayAndReturnsFilenameWhenFeatureFlagIsEnabled(): void
    {
        $templateTypeProvider = $this->createMock(PDFTemplateTypeProviderInterface::class);
        $templateTypeProvider->method('getPDFTemplateType')->willReturn('CreditSlip');

        $featureFlagStateChecker = $this->createMock(FeatureFlagStateCheckerInterface::class);
        $featureFlagStateChecker->method('isEnabled')->willReturn(true);

        $pdfRenderer = $this->createMock(PDFRendererInterface::class);
        $pdfRenderer->expects($this->once())
            ->method('render')
            ->with('CreditSlip', ['object1'], false, null)
            ->willReturn(new GeneratedPdf('%PDF-content%', 'credit-slip.pdf'));

        $generator = new PDFGenerator($templateTypeProvider, $this->createTwigPdfRendererChecker($featureFlagStateChecker), $pdfRenderer);
        $generatedPdf = $generator->generatePDFForResponse(['object1']);

        $this->assertSame('%PDF-content%', $generatedPdf->getContent());
        $this->assertSame('credit-slip.pdf', $generatedPdf->getFileName());
    }

    private function createTwigPdfRendererChecker(FeatureFlagStateCheckerInterface $featureFlagStateChecker): TwigPdfRendererChecker
    {
        $hookInformationProvider = $this->createMock(HookInformationProvider::class);
        $hookInformationProvider->method('getRegisteredModulesByHookName')->willReturn([]);

        return new TwigPdfRendererChecker($featureFlagStateChecker, $hookInformationProvider, PrestashopAutoload::getInstance());
    }
}

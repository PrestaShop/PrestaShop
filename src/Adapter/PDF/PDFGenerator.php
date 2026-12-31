<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\PDF;

use Context;
use PDF;
use PrestaShop\PrestaShop\Core\PDF\GeneratedPdf;
use PrestaShop\PrestaShop\Core\PDF\PDFGeneratorInterface;
use PrestaShop\PrestaShop\Core\PDF\PDFRendererInterface;
use PrestaShop\PrestaShop\Core\PDF\PDFTemplateTypeProviderInterface;

/**
 * Generates a PDF for a collection of objects of a given template type (one
 * instance per type, see services/adapter/pdf/generator.yml). Rendered by the
 * Twig-based pipeline when {@see TwigPdfRendererChecker} allows it, the legacy
 * PDF/HTMLTemplate/TCPDF stack otherwise.
 *
 * This is the single place that switches between the two rendering stacks —
 * every *PdfGenerator adapter (Invoice, CreditSlip, OrderReturn, DeliverySlip,
 * ShipmentDeliverySlip) delegates to a typed instance of this class instead of
 * re-implementing the feature-flag branch itself.
 */
final class PDFGenerator implements PDFGeneratorInterface
{
    public function __construct(
        private readonly PDFTemplateTypeProviderInterface $templateTypeProvider,
        private readonly TwigPdfRendererChecker $twigPdfRendererChecker,
        private readonly PDFRendererInterface $pdfRenderer
    ) {
    }

    /**
     * {@inheritdoc}
     *
     * @param bool $display true: send the PDF to the browser for download; false: return the raw bytes only
     * @param string|null $filename download filename, the one of the document type when null
     *
     * @return string raw PDF bytes, or an empty string once sent to the browser
     */
    public function generatePDF(array $objectCollection, $display = true, $filename = null): string
    {
        return $this->render($objectCollection, (bool) $display, null === $filename ? null : (string) $filename)->getContent();
    }

    /**
     * @param mixed[] $objectCollection
     */
    public function generatePDFForResponse(array $objectCollection): GeneratedPdf
    {
        return $this->render($objectCollection, false, null);
    }

    /**
     * @param mixed[] $objectCollection
     */
    private function render(array $objectCollection, bool $display, ?string $filename): GeneratedPdf
    {
        $type = $this->templateTypeProvider->getPDFTemplateType();

        if ($this->twigPdfRendererChecker->isEnabled()) {
            return $this->pdfRenderer->render($type, $objectCollection, $display, $filename);
        }

        $pdf = new PDF($objectCollection, $type, Context::getContext()->smarty);
        if (null !== $filename) {
            $pdf->filename = $filename;
        }

        return new GeneratedPdf((string) $pdf->render($display), $pdf->getFilename());
    }
}

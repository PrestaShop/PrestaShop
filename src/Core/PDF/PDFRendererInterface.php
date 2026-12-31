<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\PDF;

/**
 * Interface PDFRendererInterface defines a PDF renderer: given a collection of
 * objects and a template type (see PDFTemplateTypeProviderInterface), it builds
 * one {@see PdfDocumentInterface} per object via the matching
 * {@see PdfDocumentBuilderInterface} and assembles them into a single PDF.
 */
interface PDFRendererInterface
{
    /**
     * @param string $type template type of the objects, see PDFTemplateTypeProviderInterface
     * @param mixed[] $objects one document per object, in a single PDF
     * @param bool $display true: send the PDF to the browser for download; false: return the raw bytes only
     * @param string|null $filename download filename, the one of the document type when null
     *
     * @return GeneratedPdf raw PDF bytes, or an empty string once sent to the browser, and the filename
     */
    public function render(string $type, array $objects, bool $display = true, ?string $filename = null): GeneratedPdf;
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\PDF;

use Context;
use PrestaShop\PrestaShop\Core\PDF\Exception\PdfException;
use PrestaShop\PrestaShop\Core\PDF\GeneratedPdf;
use PrestaShop\PrestaShop\Core\PDF\PdfDocumentBuilderInterface;
use PrestaShop\PrestaShop\Core\PDF\PDFRendererEngineFactoryInterface;
use PrestaShop\PrestaShop\Core\PDF\PDFRendererInterface;

/**
 * Renders a collection of objects of a given PDF template type into a single PDF.
 *
 * Delegates HTML generation to the {@see PdfDocumentBuilderInterface} matching
 * the requested type (one document = one page group), and PDF assembly to a
 * fresh {@see PDFRendererEngineFactoryInterface}-created engine.
 */
final class PDFRenderer implements PDFRendererInterface
{
    /**
     * @param iterable<PdfDocumentBuilderInterface> $documentBuilders
     */
    public function __construct(
        private readonly iterable $documentBuilders,
        private readonly PDFRendererEngineFactoryInterface $engineFactory
    ) {
    }

    public function render(string $type, array $objects, bool $display = true, ?string $filename = null): GeneratedPdf
    {
        if (empty($objects)) {
            throw new PdfException(sprintf('No PDF document could be built for type "%s": the object collection is empty.', $type));
        }

        $builder = $this->findDocumentBuilder($type);
        $bulkMode = count($objects) > 1;

        $engine = $this->engineFactory->createEngine();
        $engine->setFontForLanguage(Context::getContext()->language->iso_code);

        foreach ($objects as $object) {
            $engine->startNewPageGroup();
            $document = $builder->build($object, $bulkMode);

            $engine->createHeader($document->getHeader());
            $engine->createPagination($document->getPagination());
            $engine->createContent($document->getContent());
            $engine->writePage();
            // The footer must be set after writePage(), or TCPDF will render it
            // on the next page group instead of the one it belongs to.
            $engine->createFooter($document->getFooter());

            $filename ??= $bulkMode ? $builder->getBulkFilename() : $document->getFilename();
        }

        if (ob_get_level() && ob_get_length() > 0) {
            ob_clean();
        }

        return new GeneratedPdf($engine->outputPdf($filename, $display), $filename);
    }

    private function findDocumentBuilder(string $type): PdfDocumentBuilderInterface
    {
        foreach ($this->documentBuilders as $documentBuilder) {
            if ($documentBuilder->supports($type)) {
                return $documentBuilder;
            }
        }

        throw new PdfException(sprintf('No PDF document builder supports the "%s" template type.', $type));
    }
}

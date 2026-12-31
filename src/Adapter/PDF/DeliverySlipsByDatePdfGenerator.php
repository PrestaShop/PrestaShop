<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\PDF;

use OrderInvoice;
use PrestaShop\PrestaShop\Core\PDF\Exception\PdfException;
use PrestaShop\PrestaShop\Core\PDF\GeneratedPdf;

/**
 * Generates the delivery slips of the invoices delivered within a date range.
 *
 * @internal
 */
final class DeliverySlipsByDatePdfGenerator
{
    public function __construct(
        private readonly PDFGenerator $pdfGenerator
    ) {
    }

    public function generatePDFForResponse(string $dateFrom, string $dateTo): GeneratedPdf
    {
        $orderInvoices = OrderInvoice::getByDeliveryDateInterval($dateFrom, $dateTo);
        if (empty($orderInvoices)) {
            throw new PdfException(sprintf('No delivery slip found between "%s" and "%s".', $dateFrom, $dateTo));
        }

        return $this->pdfGenerator->generatePDFForResponse($orderInvoices);
    }
}

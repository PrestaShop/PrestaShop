<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Classes\order;

use Order;
use OrderInvoice;
use OrderSlip;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class OrderSortDocumentsTest extends TestCase
{
    public function testDocumentsOfTheSameSecondKeepTheirCreationOrder(): void
    {
        $invoice = $this->createDocument(OrderInvoice::class, '2026-12-01 10:00:00');
        $deliverySlip = $this->createDocument(OrderInvoice::class, '2026-12-01 10:00:00');
        $deliverySlip->is_delivery = true;
        $creditSlip = $this->createDocument(OrderSlip::class, '2026-12-01 10:00:00');

        // Order::getDocuments() merges invoices, credit slips, then delivery slips
        $documents = [$invoice, $creditSlip, $deliverySlip];
        usort($documents, [Order::class, 'sortDocuments']);

        $this->assertSame([$invoice, $deliverySlip, $creditSlip], $documents);
    }

    public function testDocumentsAreSortedByDateFirst(): void
    {
        $invoice = $this->createDocument(OrderInvoice::class, '2026-12-01 10:00:02');
        $deliverySlip = $this->createDocument(OrderInvoice::class, '2026-12-01 10:00:01');
        $deliverySlip->is_delivery = true;
        $creditSlip = $this->createDocument(OrderSlip::class, '2026-12-01 10:00:00');

        $documents = [$invoice, $creditSlip, $deliverySlip];
        usort($documents, [Order::class, 'sortDocuments']);

        $this->assertSame([$creditSlip, $deliverySlip, $invoice], $documents);
    }

    /**
     * @template T of OrderInvoice|OrderSlip
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function createDocument(string $class, string $dateAdd): object
    {
        // The constructor of an ObjectModel reads the configuration, which a unit test does not boot
        $document = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $document->date_add = $dateAdd;

        return $document;
    }
}

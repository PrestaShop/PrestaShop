<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\Domain\Order\QueryResult;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderPreviewInvoiceDetails;

class OrderPreviewInvoiceDetailsTest extends TestCase
{
    public function testConstruct(): void
    {
        $instance = new OrderPreviewInvoiceDetails('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l');
        $this->assertSame('a', $instance->getFirstName());
        $this->assertSame('b', $instance->getLastName());
        $this->assertSame('c', $instance->getCompany());
        $this->assertSame('d', $instance->getVatNumber());
        $this->assertSame('e', $instance->getAddress1());
        $this->assertSame('f', $instance->getAddress2());
        $this->assertSame('g', $instance->getCity());
        $this->assertSame('h', $instance->getPostalCode());
        $this->assertSame('i', $instance->getStateName());
        $this->assertSame('j', $instance->getCountry());
        $this->assertSame('k', $instance->getEmail());
        $this->assertSame('l', $instance->getPhone());
        $this->assertNull($instance->getDNI());
    }

    public function testConstructWithDNI(): void
    {
        $instance = new OrderPreviewInvoiceDetails('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm');
        $this->assertSame('a', $instance->getFirstName());
        $this->assertSame('b', $instance->getLastName());
        $this->assertSame('c', $instance->getCompany());
        $this->assertSame('d', $instance->getVatNumber());
        $this->assertSame('e', $instance->getAddress1());
        $this->assertSame('f', $instance->getAddress2());
        $this->assertSame('g', $instance->getCity());
        $this->assertSame('h', $instance->getPostalCode());
        $this->assertSame('i', $instance->getStateName());
        $this->assertSame('j', $instance->getCountry());
        $this->assertSame('k', $instance->getEmail());
        $this->assertSame('l', $instance->getPhone());
        $this->assertSame('m', $instance->getDni());
    }
}

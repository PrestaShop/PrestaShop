<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\Domain\Order\QueryResult;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderPreviewShippingDetails;

class OrderPreviewShippingDetailsTest extends TestCase
{
    public function testConstruct(): void
    {
        $instance = new OrderPreviewShippingDetails('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm');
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
        $this->assertSame('k', $instance->getPhone());
        $this->assertSame('l', $instance->getCarrierName());
        $this->assertSame('m', $instance->getTrackingNumber());
        $this->assertNull($instance->getDNI());
        $this->assertNull($instance->getTrackingUrl());
    }

    public function testConstructWithDNI(): void
    {
        $instance = new OrderPreviewShippingDetails('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n');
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
        $this->assertSame('k', $instance->getPhone());
        $this->assertSame('l', $instance->getCarrierName());
        $this->assertSame('m', $instance->getTrackingNumber());
        $this->assertSame('n', $instance->getDni());
        $this->assertNull($instance->getTrackingUrl());
    }

    public function testConstructWithTrackingUrl(): void
    {
        $instance = new OrderPreviewShippingDetails('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o');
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
        $this->assertSame('k', $instance->getPhone());
        $this->assertSame('l', $instance->getCarrierName());
        $this->assertSame('m', $instance->getTrackingNumber());
        $this->assertSame('n', $instance->getDni());
        $this->assertSame('o', $instance->getTrackingUrl());
    }
}

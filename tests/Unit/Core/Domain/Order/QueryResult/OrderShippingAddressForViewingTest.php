<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\Domain\Order\QueryResult;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderShippingAddressForViewing;

class OrderShippingAddressForViewingTest extends TestCase
{
    public function testConstruct(): void
    {
        $instance = new OrderShippingAddressForViewing(1, 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k');
        $this->assertSame(1, $instance->getAddressId());
        $this->assertSame('a b', $instance->getFullName());
        $this->assertSame('c', $instance->getCompanyName());
        $this->assertSame('d', $instance->getAddress1());
        $this->assertSame('e', $instance->getAddress2());
        $this->assertSame('f', $instance->getStateName());
        $this->assertSame('g', $instance->getCityName());
        $this->assertSame('h', $instance->getCountryName());
        $this->assertSame('i', $instance->getPostCode());
        $this->assertSame('j', $instance->getPhoneNumber());
        $this->assertSame('k', $instance->getMobilePhoneNumber());
        $this->assertNull($instance->getVatNumber());
        $this->assertNull($instance->getDni());
    }

    public function testConstructWithVatNumber(): void
    {
        $instance = new OrderShippingAddressForViewing(1, 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l');
        $this->assertSame(1, $instance->getAddressId());
        $this->assertSame('a b', $instance->getFullName());
        $this->assertSame('c', $instance->getCompanyName());
        $this->assertSame('d', $instance->getAddress1());
        $this->assertSame('e', $instance->getAddress2());
        $this->assertSame('f', $instance->getStateName());
        $this->assertSame('g', $instance->getCityName());
        $this->assertSame('h', $instance->getCountryName());
        $this->assertSame('i', $instance->getPostCode());
        $this->assertSame('j', $instance->getPhoneNumber());
        $this->assertSame('k', $instance->getMobilePhoneNumber());
        $this->assertSame('l', $instance->getVatNumber());
        $this->assertNull($instance->getDni());
    }

    public function testConstructWithDNI(): void
    {
        $instance = new OrderShippingAddressForViewing(1, 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm');
        $this->assertSame(1, $instance->getAddressId());
        $this->assertSame('a b', $instance->getFullName());
        $this->assertSame('c', $instance->getCompanyName());
        $this->assertSame('d', $instance->getAddress1());
        $this->assertSame('e', $instance->getAddress2());
        $this->assertSame('f', $instance->getStateName());
        $this->assertSame('g', $instance->getCityName());
        $this->assertSame('h', $instance->getCountryName());
        $this->assertSame('i', $instance->getPostCode());
        $this->assertSame('j', $instance->getPhoneNumber());
        $this->assertSame('k', $instance->getMobilePhoneNumber());
        $this->assertSame('l', $instance->getVatNumber());
        $this->assertSame('m', $instance->getDni());
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use AddressChecksum;
use Cart;
use CartChecksum;
use PHPUnit\Framework\TestCase;

final class CartChecksumTest extends TestCase
{
    public function testLanguageChangePreservesCheckoutProgress(): void
    {
        // Calculate the checksum for a cart with one product
        $cart = $this->createStub(Cart::class);
        $cart->method('getProducts')->willReturn([
            ['id_shop' => 1, 'id_product' => 1, 'id_product_attribute' => 0, 'cart_quantity' => 1, 'total_wt' => 10],
        ]);
        $cart->id_lang = 1;
        $cart->id_currency = 1;
        $checksum = new CartChecksum(new AddressChecksum());
        $original = $checksum->generateChecksum($cart);

        // Switching languages keeps completed checkout steps valid
        $cart->id_lang = 2;
        self::assertSame($original, $checksum->generateChecksum($cart));

        // Switching currencies still invalidates the stored checkout state
        $cart->id_currency = 2;
        self::assertNotSame($original, $checksum->generateChecksum($cart));
    }
}

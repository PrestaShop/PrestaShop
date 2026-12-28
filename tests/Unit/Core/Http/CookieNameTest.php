<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Http\CookieName;

final class CookieNameTest extends TestCase
{
    public function testShopCookieNamesUseThePayloadFormatAndKeepTheirScope(): void
    {
        $this->assertSame('PrestaShop-' . md5('shop-cookie-v1:psAdminexample.com'), CookieName::forContext('psAdmin', 'example.com', false));
        $this->assertSame('PrestaShop-' . md5('shop-cookie-v1:ps-s7example.com'), CookieName::forContext('ps-s7', 'example.com', false));
        $this->assertSame('PrestaShop-' . md5('shop-cookie-v1:ps-sg7.example.com'), CookieName::forContext('ps-sg7', '.example.com', false));
        $this->assertNotSame(CookieName::forContext('ps-s7', 'example.com', false), CookieName::forContext('ps-s7', 'shop.example.com', false));
    }

    public function testModuleAndStandaloneCookieNamesStayCompatible(): void
    {
        $this->assertSame('PrestaShop-' . md5(_PS_VERSION_ . 'module-psAdminexample.com'), CookieName::forContext('module-psAdmin', 'example.com', false));
        $this->assertSame('PrestaShop-' . md5('psAdminexample.com'), CookieName::forContext('psAdmin', 'example.com', true));
    }

    public function testOnlyReceivedLegacyNamesForTheCurrentCookieAreMatched(): void
    {
        $names = [
            'PrestaShop-' . md5('1.7.8.11ps-sg7.example.com'),
            'PrestaShop-' . md5('8.2.9ps-sg7.example.com'),
            'PrestaShop-' . md5('9.2.1ps-sg7.example.com'),
            'PrestaShop-' . md5(_PS_VERSION_ . 'ps-sg7.example.com'),
        ];
        $request = array_fill_keys([
            ...$names,
            'PrestaShop-' . md5('8.2.9ps-sg8.example.com'),
            'PrestaShop-' . md5('8.2.9ps-sg7shop.example.com'),
            'PrestaShop-' . md5('8.2.9psAdmin.example.com'),
            'PrestaShop-' . md5('8.2.9custom-module.example.com'),
            CookieName::forContext('ps-sg7', '.example.com', false),
        ], 'payload');

        $this->assertSame($names, iterator_to_array(CookieName::legacyNamesInRequest('ps-sg7', '.example.com', $request)));
        $this->assertSame([], iterator_to_array(CookieName::legacyNamesInRequest('ps-sg7', '.example.com', [])));
    }
}

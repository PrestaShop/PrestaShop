<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util\Url;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Util\Url\UrlCleaner;

class UrlCleanerTest extends TestCase
{
    /**
     * @dataProvider getUrlsToClean
     *
     * @param string $url
     * @param array $removedParams
     * @param string $expectedUrl
     */
    public function testCleanUrl(string $url, array $removedParams, string $expectedUrl): void
    {
        $cleanUrl = UrlCleaner::cleanUrl($url, $removedParams);
        $this->assertEquals($expectedUrl, $cleanUrl);
    }

    public function getUrlsToClean(): iterable
    {
        yield 'clean absolute url _token' => [
            'http://localhost/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            'http://localhost/admin-dev/product/page',
        ];

        yield 'clean absolute url https _token' => [
            'https://localhost/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            'https://localhost/admin-dev/product/page',
        ];

        yield 'clean absolute url without params to remove' => [
            'http://localhost/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg',
            [],
            'http://localhost/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg',
        ];

        yield 'clean absolute url _token and parameter before' => [
            'http://localhost/admin-dev/product/page?productId=42&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            'http://localhost/admin-dev/product/page?productId=42',
        ];

        yield 'clean absolute url _token and parameter after' => [
            'http://localhost/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg&productId=42',
            ['_token'],
            'http://localhost/admin-dev/product/page?productId=42',
        ];

        yield 'clean absolute url _token and parameter before and after' => [
            'http://localhost/admin-dev/product/page?combinationId=51&_token=sdfgsdfgsdfgsdfg&productId=42',
            ['_token'],
            'http://localhost/admin-dev/product/page?combinationId=51&productId=42',
        ];

        yield 'clean absolute url _token empty query' => [
            'http://localhost/admin-dev/product/page?',
            ['_token'],
            'http://localhost/admin-dev/product/page',
        ];

        yield 'clean absolute url _token and fragment' => [
            'http://localhost/admin-dev/product/page?combinationId=51&_token=sdfgsdfgsdfgsdfg&productId=42#anchor',
            ['_token'],
            'http://localhost/admin-dev/product/page?combinationId=51&productId=42#anchor',
        ];

        yield 'clean relative url _token' => [
            '/admin-dev/product/page?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/product/page',
        ];

        yield 'clean url _token without _token' => [
            'http://localhost/admin-dev/product/page?combinationId=51&productId=42',
            ['_token'],
            'http://localhost/admin-dev/product/page?combinationId=51&productId=42',
        ];

        yield 'clean url _token without parameters' => [
            'http://localhost/admin-dev/product/page',
            ['_token'],
            'http://localhost/admin-dev/product/page',
        ];

        yield 'clean url setShopContext without parameters' => [
            'http://localhost/admin-dev/product/page?setShopContext=s-1',
            ['setShopContext'],
            'http://localhost/admin-dev/product/page',
        ];

        yield 'clean url setShopContext with full domain' => [
            'http://www.myshop.com/admin-dev/product/page?setShopContext=s-1',
            ['setShopContext'],
            'http://www.myshop.com/admin-dev/product/page',
        ];

        yield 'clean url setShopContext with sub domain' => [
            'http://www.demo.myshop.com/admin-dev/product/page?setShopContext=s-1',
            ['setShopContext'],
            'http://www.demo.myshop.com/admin-dev/product/page',
        ];

        yield 'clean url setShopContext in url with port username and password' => [
            'http://username:password@hostname:9090/path?arg=value&setShopContext=s-1#anchor',
            ['setShopContext'],
            'http://username:password@hostname:9090/path?arg=value#anchor',
        ];

        yield 'clean url setShopContext in url with port username and password and no scheme defined' => [
            '//username:password@hostname:9090/path?arg=value&setShopContext=s-1#anchor',
            ['setShopContext'],
            'username:password@hostname:9090/path?arg=value#anchor',
        ];

        yield 'clean bloubibulga' => [
            'bloubibulga',
            ['setShopContext'],
            '/bloubibulga',
        ];

        yield 'clean url setShopContext in url with port username and password and associative array parameters' => [
            'http://usr:pss@example.com:81/mypath/myfile.html?a=b&b[4]=2&setShopContext=s-1&b[6]=3#myfragment',
            ['setShopContext'],
            'http://usr:pss@example.com:81/mypath/myfile.html?a=b&b[4]=2&b[6]=3#myfragment',
        ];

        yield 'clean url setShopContext in url with port username and password and form property path parameters' => [
            'http://usr:pss@example.com:81/mypath/myfile.html?form[toto][field]=test&setShopContext=s-1&b[6]=3&team[players][]=42&team[players][]=51#myfragment',
            ['setShopContext'],
            'http://usr:pss@example.com:81/mypath/myfile.html?form[toto][field]=test&b[6]=3&team[players][0]=42&team[players][1]=51#myfragment',
        ];

        yield 'clean url with action without value, the action parameter at the end must remain without value' => [
            'index.php?controller=AdminCartRules&addcart_rule',
            [],
            '/index.php?controller=AdminCartRules&addcart_rule',
        ];

        yield 'clean url with action without value, the action parameter in the middle must remain without value' => [
            '/index.php?controller=AdminCartRules&addcart_rule&titi=tata',
            [],
            '/index.php?controller=AdminCartRules&addcart_rule&titi=tata',
        ];

        yield 'clean url with action without value, the action parameter at the beginning must remain without value' => [
            '/index.php?addcart_rule&controller=AdminCartRules&titi=tata',
            [],
            '/index.php?addcart_rule&controller=AdminCartRules&titi=tata',
        ];

        yield 'clean url with action with empty value, the action parameter in the middle must remain with empty value' => [
            'index.php?controller=AdminCartRules&addcart_rule=&titi=tata',
            [],
            '/index.php?controller=AdminCartRules&addcart_rule=&titi=tata',
        ];

        yield 'clean url with action with empty value, the action parameter at the end must remain with empty value' => [
            'index.php?controller=AdminCartRules&addcart_rule=',
            [],
            '/index.php?controller=AdminCartRules&addcart_rule=',
        ];

        yield 'clean url with action with empty value, the action parameter at the beginnin must remain with empty value' => [
            'index.php?addcart_rule=&controller=AdminCartRules&titi=tata',
            [],
            '/index.php?addcart_rule=&controller=AdminCartRules&titi=tata',
        ];

        yield 'clean url with valueless parameter containing regex delimiter slash' => [
            '/admin-dev/index.php?foo/bar&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?foo%2Fbar',
        ];

        yield 'clean url with valueless parameter containing percent-encoded slash' => [
            '/admin-dev/index.php?a%2Fb&c=1',
            [],
            '/admin-dev/index.php?a%2Fb&c=1',
        ];

        yield 'clean url with valueless parameter containing regex metacharacter parenthesis' => [
            '/admin-dev/index.php?foo(bar&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?foo%28bar',
        ];

        yield 'clean url with valueless parameter containing trailing backslash' => [
            '/admin-dev/index.php?foo\\&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?foo%5C',
        ];

        yield 'clean url with valueless parameter containing backreference-like sequence' => [
            '/admin-dev/index.php?a$0b&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?a%240b',
        ];

        yield 'clean url with valueless parameter containing colon' => [
            '/admin-dev/index.php?foo:bar&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?foo%3Abar',
        ];

        yield 'clean url with valueless parameter containing percent-encoded plus' => [
            '/admin-dev/index.php?a%2Bb&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?a%2Bb',
        ];

        yield 'clean url with numeric valueless parameter' => [
            '/admin-dev/index.php?42&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?42',
        ];

        yield 'clean url with numeric valueless parameter sharing suffix with another numeric parameter' => [
            '/admin-dev/index.php?0&10=x&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/admin-dev/index.php?0&10=x',
        ];

        yield 'clean url with valueless parameter sharing suffix with valued parameter' => [
            '/index.php?my_action=1&action&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?my_action=1&action',
        ];

        yield 'clean url with valueless parameter sharing suffix with empty-valued parameter' => [
            '/index.php?my_action=&action&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?my_action=&action',
        ];

        yield 'clean url with valueless parameter sharing suffix with removed parameter' => [
            '/index.php?my_action=1&action',
            ['my_action'],
            '/index.php?action',
        ];

        yield 'clean url with valueless parameter appearing inside another parameter value' => [
            '/index.php?ref=action=1&action&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?ref=action%3D1&action',
        ];

        yield 'clean url with duplicate parameter ending as valueless' => [
            '/index.php?action=1&action',
            [],
            '/index.php?action',
        ];

        yield 'clean url with duplicate parameter ending as empty-valued' => [
            '/index.php?action&action=',
            [],
            '/index.php?action=',
        ];

        yield 'clean url with array keys containing 5, B, D and percent-encoded characters' => [
            'http://example.com/path?b[5]=2&form[B][ID][a%20b]=val&filter[15]=a&setShopContext=s-1',
            ['setShopContext'],
            'http://example.com/path?b[5]=2&form[B][ID][a%20b]=val&filter[15]=a',
        ];

        yield 'clean url with array key containing literal percent-encoded opening bracket' => [
            'http://example.com/path?a[x%5By]=1&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            'http://example.com/path?a[x%5By]=1',
        ];

        yield 'clean url with valueless parameter containing percent-encoded equals' => [
            '/index.php?foo%3Dbar&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?foo%3Dbar',
        ];

        yield 'clean url with non-ascii utf-8 valueless parameter and array subscript' => [
            '/index.php?café&filtre[été]=1&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?caf%C3%A9&filtre[%C3%A9t%C3%A9]=1',
        ];

        yield 'clean url with mixed valueless, empty-valued, and zero-valued parameters' => [
            '/index.php?a&b=&c&d=0&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?a&b=&c&d=0',
        ];

        yield 'clean url with array parameter overridden by valueless scalar parameter' => [
            '/index.php?foo[bar]=1&foo',
            [],
            '/index.php?foo',
        ];

        yield 'clean url with valueless scalar parameter overridden by array parameter' => [
            '/index.php?foo&foo[bar]=1',
            [],
            '/index.php?foo[bar]=1',
        ];

        yield 'clean url preserves percent-encoded brackets inside parameter values' => [
            'http://example.com/path?q=%5Bhello%5D&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            'http://example.com/path?q=%5Bhello%5D',
        ];

        yield 'clean url preserves percent-encoded brackets inside embedded redirect url value' => [
            '/index.php?back=https%3A%2F%2Fshop.test%2Fpath%3Fb%5B4%5D%3D2&_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '/index.php?back=https%3A%2F%2Fshop.test%2Fpath%3Fb%5B4%5D%3D2',
        ];

        yield 'clean malformed url with triple slash returns empty string' => [
            'http:///admin-dev/index.php?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '',
        ];

        yield 'clean malformed url with missing host before port returns empty string' => [
            'http://:80/path?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '',
        ];

        yield 'clean malformed relative url with triple leading slash returns empty string' => [
            '///admin-dev/index.php?_token=sdfgsdfgsdfgsdfg',
            ['_token'],
            '',
        ];
    }

    /**
     * @dataProvider getMalformedUrls
     */
    public function testCleanMalformedUrlEmitsNoPhpErrors(string $url, array $removedParams): void
    {
        $capturedErrors = [];
        set_error_handler(static function (int $severity, string $message) use (&$capturedErrors): bool {
            $capturedErrors[] = [$severity, $message];

            return true;
        });

        try {
            $cleanUrl = UrlCleaner::cleanUrl($url, $removedParams);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('', $cleanUrl);
        $this->assertSame([], $capturedErrors);
    }

    public static function getMalformedUrls(): iterable
    {
        yield 'triple slash after scheme' => ['http:///admin-dev/index.php?_token=abc', ['_token']];
        yield 'missing host before port' => ['http://:80/path?_token=abc', ['_token']];
        yield 'triple leading slash' => ['///admin-dev/index.php?_token=abc', ['_token']];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Security;

use HTMLPurifier_AttrDef_URI;
use HTMLPurifier_Config;
use HTMLPurifier_Context;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Security\SrcsetAttributeDefinition;

class SrcsetAttributeDefinitionTest extends TestCase
{
    private HTMLPurifier_Config $config;

    private HTMLPurifier_Context $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = HTMLPurifier_Config::createDefault();
        // No definition cache: the test must not write into the library folder.
        $this->config->set('Cache.DefinitionImpl', null);
        $this->context = new HTMLPurifier_Context();
    }

    /**
     * @dataProvider provideValidLists
     */
    public function testValidListIsKeptInOneForm(string $expected, string $srcset): void
    {
        $definition = new SrcsetAttributeDefinition();

        $this->assertSame($expected, $definition->validate($srcset, $this->config, $this->context));
        $this->assertSame(
            $expected,
            $definition->validate($expected, $this->config, $this->context),
            'A second pass must not change the list again.'
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideValidLists(): iterable
    {
        yield 'widths' => ['/img/a-480.webp 480w, /img/a-768.webp 768w', '/img/a-480.webp 480w, /img/a-768.webp 768w'];
        yield 'densities' => ['/img/a.webp 1x, /img/a@2x.webp 2x, /img/a@1.5x.webp 1.5x', '/img/a.webp 1x, /img/a@2x.webp 2x, /img/a@1.5x.webp 1.5x'];
        yield 'one URL without descriptor' => ['/img/a.webp', '/img/a.webp'];
        yield 'absolute URLs' => [
            'https://example.com/img/a-480.webp 480w, https://example.com/img/a-768.webp 768w',
            'https://example.com/img/a-480.webp 480w, https://example.com/img/a-768.webp 768w',
        ];
        yield 'no space after the comma' => ['/img/a.webp 1x, /img/b.webp 2x', '/img/a.webp 1x,/img/b.webp 2x'];
        yield 'line breaks and repeated spaces' => ['/img/a.webp 480w, /img/b.webp 768w', "  /img/a.webp   480w ,\n\t/img/b.webp 768w  "];
        yield 'trailing comma' => ['/img/a.webp 480w, /img/b.webp 768w', '/img/a.webp 480w, /img/b.webp 768w,'];
        yield 'URL without descriptor ends at its comma' => ['/img/a.webp, /img/b.webp 2x', '/img/a.webp, /img/b.webp 2x'];
        yield 'commas inside a URL' => [
            'https://cdn.example.com/w_480,q_80/a.jpg 480w, https://cdn.example.com/w_768,q_80/a.jpg 768w',
            'https://cdn.example.com/w_480,q_80/a.jpg 480w, https://cdn.example.com/w_768,q_80/a.jpg 768w',
        ];
    }

    /**
     * @dataProvider provideInvalidLists
     */
    public function testInvalidListIsRefused(string $srcset): void
    {
        $definition = new SrcsetAttributeDefinition();

        $this->assertFalse($definition->validate($srcset, $this->config, $this->context));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidLists(): iterable
    {
        yield 'empty' => [''];
        yield 'white space and commas only' => [" ,\n, "];
        yield 'javascript: URL' => ['javascript:alert(1) 1x'];
        yield 'javascript: URL after a valid candidate' => ['/img/a.webp 480w, javascript:alert(1) 768w'];
        yield 'scheme without anything after it' => ['http:// 1x'];
        yield 'unit that is no descriptor' => ['/img/a.webp 480px'];
        yield 'width of zero' => ['/img/a.webp 0w'];
        yield 'negative density' => ['/img/a.webp -1x'];
        yield 'two descriptors' => ['/img/a.webp 480w 2x'];
        yield 'markup in place of a descriptor' => ['/img/a.webp 480w onerror=alert(1)'];
        yield 'more candidates than an author writes' => [implode(', ', array_map(
            static fn (int $width): string => sprintf('/img/a-%d.webp %dw', $width, $width),
            range(100, 3300, 100)
        ))];
    }

    /**
     * A URL is accepted in srcset exactly when the definition of img's src accepts it, and written the same way.
     *
     * @dataProvider provideUrls
     */
    public function testUrlIsJudgedAsInSrc(string $url): void
    {
        $inSrc = (new HTMLPurifier_AttrDef_URI(true))->validate($url, $this->config, $this->context);
        $inSrcset = (new SrcsetAttributeDefinition())->validate($url . ' 2x', $this->config, $this->context);

        $this->assertSame(
            $inSrc === false || $inSrc === '' ? false : $inSrc . ' 2x',
            $inSrcset
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUrls(): iterable
    {
        yield 'relative path' => ['img/a.webp'];
        yield 'absolute path with query' => ['/img/a.webp?v=2&w=480'];
        yield 'https' => ['https://example.com/img/a.webp'];
        yield 'protocol-relative' => ['//example.com/img/a.webp'];
        yield 'characters that get encoded' => ['/img/a"b<c>.webp'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'data' => ['data:image/png;base64,iVBORw0KGgo='];
        yield 'mailto' => ['mailto:someone@example.com'];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Configuration;
use PHPUnit\Framework\TestCase;
use Tools;

class ToolsPurifyHtmlResponsiveImageTest extends TestCase
{
    /**
     * Tools::purifyHTML() returns its input untouched when the purifier is switched off, which would make
     * every assertion below pass without the purifier ever running. Fail loudly instead.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (!Configuration::get('PS_USE_HTMLPURIFIER')) {
            $this->fail('PS_USE_HTMLPURIFIER is off, so Tools::purifyHTML() is a passthrough and this test would assert nothing.');
        }
    }

    /**
     * @dataProvider provideKeptAttributes
     */
    public function testResponsiveImageAttributesSurvivePurification(string $expected, string $html): void
    {
        $purified = Tools::purifyHTML($html);

        $this->assertStringContainsString(
            $expected,
            $purified,
            sprintf('%s was dropped by HTML Purifier. Purified output: %s', $expected, $purified)
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideKeptAttributes(): iterable
    {
        yield 'img srcset' => [
            'srcset="/img/a-480.webp 480w, /img/a-768.webp 768w"',
            '<img src="/img/a.png" alt="A" srcset="/img/a-480.webp 480w, /img/a-768.webp 768w" />',
        ];
        yield 'img sizes' => [
            'sizes="(min-width: 1200px) 860px, calc(100vw - 32px)"',
            '<img src="/img/a.png" alt="A" srcset="/img/a-480.webp 480w" sizes="(min-width: 1200px) 860px, calc(100vw - 32px)" />',
        ];
        yield 'img loading' => ['loading="lazy"', '<img src="/img/a.png" alt="A" loading="lazy" />'];
        yield 'img decoding' => ['decoding="async"', '<img src="/img/a.png" alt="A" decoding="async" />'];
        yield 'source srcset' => [
            'srcset="/img/a-480.webp 480w, /img/a-768.webp 768w"',
            '<picture><source srcset="/img/a-480.webp 480w, /img/a-768.webp 768w" type="image/webp" /><img src="/img/a.png" alt="A" /></picture>',
        ];
        yield 'source sizes' => [
            'sizes="100vw"',
            '<picture><source srcset="/img/a-480.webp 480w" sizes="100vw" type="image/webp" /><img src="/img/a.png" alt="A" /></picture>',
        ];
        yield 'source media' => [
            'media="(min-width: 768px)"',
            '<picture><source srcset="/img/wide.webp" media="(min-width: 768px)" /><img src="/img/a.png" alt="A" /></picture>',
        ];
        yield 'source width' => [
            'width="1520"',
            '<picture><source srcset="/img/wide.webp" width="1520" height="855" /><img src="/img/a.png" alt="A" /></picture>',
        ];
        yield 'source height' => [
            'height="855"',
            '<picture><source srcset="/img/wide.webp" width="1520" height="855" /><img src="/img/a.png" alt="A" /></picture>',
        ];
    }

    /**
     * Keeping these attributes must not widen what else may be put on an image.
     *
     * @dataProvider provideRemovedMarkup
     */
    public function testOtherMarkupIsStillRemoved(string $needle, string $html): void
    {
        $purified = Tools::purifyHTML($html);

        $this->assertStringNotContainsString(
            $needle,
            $purified,
            sprintf('"%s" survived purification. Purified output: %s', $needle, $purified)
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRemovedMarkup(): iterable
    {
        yield 'javascript: URL in img srcset' => ['srcset', '<img src="/img/a.png" alt="A" srcset="javascript:alert(1) 1x" />'];
        yield 'javascript: URL after a valid candidate' => ['srcset', '<img src="/img/a.png" alt="A" srcset="/img/a.webp 1x, javascript:alert(1) 2x" />'];
        yield 'javascript: URL in source srcset' => ['javascript:', '<picture><source srcset="javascript:alert(1)" /><img src="/img/a.png" alt="A" /></picture>'];
        yield 'descriptor that is none' => ['srcset', '<img src="/img/a.png" alt="A" srcset="/img/a.webp 480px" />'];
        yield 'quotes in srcset do not open a new attribute' => ['onerror="', '<img src="/img/a.png" alt="A" srcset="/img/a.webp&quot; onerror=&quot;alert(1) 1x" />'];
        yield 'quotes in sizes do not open a new attribute' => ['onerror="', '<img src="/img/a.png" alt="A" sizes="100vw&quot; onerror=&quot;alert(1)" />'];
        yield 'loading with an invalid value' => ['loading', '<img src="/img/a.png" alt="A" loading="never" />'];
        yield 'decoding with an invalid value' => ['decoding', '<img src="/img/a.png" alt="A" decoding="later" />'];
        yield 'event handler next to srcset' => ['onerror', '<img src="/img/a.png" alt="A" srcset="/img/a.webp 1x" onerror="alert(1)" />'];
        yield 'fetchpriority' => ['fetchpriority', '<img src="/img/a.png" alt="A" fetchpriority="high" />'];
        yield 'source width that is no number' => ['width', '<picture><source srcset="/img/wide.webp" width="expression(alert(1))" /><img src="/img/a.png" alt="A" /></picture>'];
    }

    /**
     * A picture as an image tool writes it comes back with every attribute, and a second save changes nothing.
     */
    public function testPictureIsKeptAndStableOnASecondSave(): void
    {
        $html = '<figure><picture>'
            . '<source srcset="/img/chart-480.webp 480w, /img/chart-768.webp 768w, /img/chart-1080.webp 1080w" sizes="(min-width: 1200px) 860px, calc(100vw - 32px)" type="image/webp" />'
            . '<img src="/img/chart.png" alt="Size chart" width="1520" height="1515" loading="lazy" decoding="async" />'
            . '</picture></figure>';
        $expected = '<figure><picture>'
            . '<source srcset="/img/chart-480.webp 480w, /img/chart-768.webp 768w, /img/chart-1080.webp 1080w" sizes="(min-width: 1200px) 860px, calc(100vw - 32px)" type="image/webp"></source>'
            . '<img src="/img/chart.png" alt="Size chart" width="1520" height="1515" loading="lazy" decoding="async" />'
            . '</picture></figure>';

        $purified = Tools::purifyHTML($html);

        $this->assertSame($expected, $purified);
        $this->assertSame($expected, Tools::purifyHTML($purified));
    }

    /**
     * Markup without the new attributes is purified exactly as before the change (expected values recorded on
     * the base branch): no image loses an attribute or is removed because it lacks one of the new ones.
     *
     * @dataProvider provideUnrelatedMarkup
     */
    public function testUnrelatedMarkupIsPurifiedAsBefore(string $expected, string $html): void
    {
        $this->assertSame($expected, Tools::purifyHTML($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnrelatedMarkup(): iterable
    {
        yield 'image' => ['<img src="/img/a.png" alt="A" />', '<img src="/img/a.png" alt="A" />'];
        yield 'image with size and title' => [
            '<img src="/img/b.png" alt="" width="100" height="50" title="B" />',
            '<img src="/img/b.png" alt="" width="100" height="50" title="B" />',
        ];
        yield 'picture without responsive attributes' => [
            '<picture><source src="/img/a.webp" type="image/webp"></source><img src="/img/a.png" alt="A" /></picture>',
            '<picture><source src="/img/a.webp" type="image/webp" /><img src="/img/a.png" alt="A" /></picture>',
        ];
        yield 'video with source' => [
            '<video controls="" width="320"><source src="/media/a.mp4" type="video/mp4"></source></video>',
            '<video controls="controls" width="320"><source src="/media/a.mp4" type="video/mp4" /></video>',
        ];
        yield 'linked image' => [
            '<a href="/page"><img src="/img/a.png" alt="A" class="cover" /></a>',
            '<a href="/page"><img src="/img/a.png" alt="A" class="cover" /></a>',
        ];
    }
}

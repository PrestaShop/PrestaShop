<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use Context;
use Language;
use Media;
use PHPUnit\Framework\TestCase;

class MediaTest extends TestCase
{
    private const DIR = '/tests/Resources/media_rtl/';

    private $previousLanguage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousLanguage = Context::getContext()->language;
    }

    protected function tearDown(): void
    {
        Context::getContext()->language = $this->previousLanguage;
        parent::tearDown();
    }

    /**
     * @dataProvider provideRtlStylesheets
     */
    public function testRtlLanguagesGetTheRtlTwinOfAStylesheet(string $uri, string $expected): void
    {
        $this->useLanguage(true);

        $this->assertSame([$expected => 'all'], Media::getCSSPath($uri));
    }

    public static function provideRtlStylesheets(): iterable
    {
        yield 'plain path' => [self::DIR . 'theme.css', self::DIR . 'theme_rtl.css'];
        // The back office adds its theme stylesheets with a version, e.g. theme.css?v=9.2.1
        yield 'with a version query string' => [self::DIR . 'theme.css?v=9.2.1', self::DIR . 'theme_rtl.css?v=9.2.1'];
        yield 'without an RTL twin, the stylesheet itself' => [self::DIR . 'no_rtl_twin.css?v=9.2.1', self::DIR . 'no_rtl_twin.css?v=9.2.1'];
    }

    public function testLtrLanguagesKeepTheStylesheet(): void
    {
        $this->useLanguage(false);

        $this->assertSame([self::DIR . 'theme.css?v=9.2.1' => 'all'], Media::getCSSPath(self::DIR . 'theme.css?v=9.2.1'));
    }

    public function testTheRtlTwinIsNotLookedForWhenNotNeeded(): void
    {
        $this->useLanguage(true);

        $this->assertSame([self::DIR . 'theme.css?v=9.2.1' => 'all'], Media::getCSSPath(self::DIR . 'theme.css?v=9.2.1', 'all', false));
    }

    private function useLanguage(bool $isRtl): void
    {
        $language = $this->getMockBuilder(Language::class)->disableOriginalConstructor()->getMock();
        $language->is_rtl = $isRtl;
        Context::getContext()->language = $language;
    }
}

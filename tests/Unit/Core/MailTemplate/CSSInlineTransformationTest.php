<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\MailTemplate;

use DOMNode;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\Transformation\CSSInlineTransformation;
use Symfony\Component\DomCrawler\Crawler;

class CSSInlineTransformationTest extends TestCase
{
    public function testConstructor(): void
    {
        $transformation = new CSSInlineTransformation();
        $this->assertNotNull($transformation);
    }

    public function testSetters(): void
    {
        $transformation = new CSSInlineTransformation();

        $languageMock = $this->getMockBuilder(LanguageInterface::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $this->assertEquals($transformation, $transformation->setLanguage($languageMock));
    }

    /**
     * @dataProvider getContentWithoutRoot
     */
    public function testApplyWithoutRootElement(string $templateContent): void
    {
        $transformation = new CSSInlineTransformation();

        $this->assertSame($templateContent, $transformation->apply($templateContent, []));
    }

    public static function getContentWithoutRoot(): array
    {
        return [
            'empty string' => [''],
            'spaces' => ['   '],
            'tabs' => ["\t\t"],
            'line feeds' => ["\n\n"],
            'carriage returns' => ["\r\r"],
            'CRLF' => ["\r\n"],
            'mixed whitespace' => [" \t\r\n \n\t "],
            'comment only' => ['<!-- {shop_url} still belongs to the original content -->'],
            'doctype only' => ['<!DOCTYPE html>'],
            'nested comment marker' => ['<!-- outer <!-- inner -->'],
            'comment and doctype' => ["\n<!-- header -->\n<!DOCTYPE html>\n"],
        ];
    }

    public function testApplyWithTextAfterDoctype(): void
    {
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply('<!DOCTYPE html>visible content', []);

        $crawler = new Crawler($transformedHtml);
        $this->assertSame('visible content', $crawler->filter('body')->text());
    }

    public function testApplyWithZeroContent(): void
    {
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply('0', []);

        $this->assertNotSame('0', $transformedHtml);
        $crawler = new Crawler($transformedHtml);
        $this->assertSame('0', $crawler->filter('body')->text());
    }

    public function testSimpleCss(): void
    {
        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css/titles.css');
        $simpleHtml = $this->createSimpleHtml($cssPath);
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply($simpleHtml, []);
        $this->assertNotEquals($simpleHtml, $transformedHtml);

        $crawler = new Crawler($transformedHtml);
        $titleTags = $crawler->filter('h1');
        $this->assertCount(1, $titleTags);
        $this->assertStyle($titleTags->getNode(0), [
            'color' => '#fff',
            'font-size' => '14px',
            'font-weight' => 'bold',
        ]);
    }

    public function testNonExistentCss()
    {
        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css') . '/not_found.css';
        $simpleHtml = $this->createSimpleHtml($cssPath);
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply($simpleHtml, []);
        $this->assertNotNull($transformedHtml);

        $crawler = new Crawler($transformedHtml);
        $titleTags = $crawler->filter('h1');
        $this->assertCount(1, $titleTags);
        $this->assertStyle($titleTags->getNode(0), []);
    }

    public function testCssSizes()
    {
        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css') . '/sizes.css';
        $simpleHtml = $this->createSimpleHtml($cssPath);
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply($simpleHtml, []);
        $this->assertNotNull($transformedHtml);

        $crawler = new Crawler($transformedHtml);
        $spanTags = $crawler->filter('.account_details');
        $this->assertCount(1, $spanTags);
        $spanTag = $spanTags->getNode(0);
        $widthAttribute = $spanTag->attributes->getNamedItem('width');
        $this->assertNotNull($widthAttribute);
        $this->assertEquals(100, $widthAttribute->nodeValue);
    }

    public function testCssOverride()
    {
        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css') . '/override.css';
        $simpleHtml = $this->createSimpleHtml($cssPath);
        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply($simpleHtml, []);
        $this->assertNotNull($transformedHtml);

        $crawler = new Crawler($transformedHtml);
        $divTags = $crawler->filter('.promo_code');
        $this->assertCount(2, $divTags);

        $firstDiv = $divTags->getNode(0);
        $bgColorAttribute = $firstDiv->attributes->getNamedItem('bgcolor');
        $this->assertNotNull($bgColorAttribute);
        $this->assertEquals('#ff0000', $bgColorAttribute->nodeValue);
        $this->assertStyle($firstDiv, ['background-color' => '#ff0000']);

        $secondDiv = $divTags->getNode(1);
        $bgColorAttribute = $secondDiv->attributes->getNamedItem('bgcolor');
        $this->assertNotNull($bgColorAttribute);
        $this->assertEquals('#00ff00', $bgColorAttribute->nodeValue);
        $this->assertStyle($secondDiv, ['background-color' => '#00ff00']);
    }

    public function testMultipleCss()
    {
        $html = <<<'HTML'
            <!DOCTYPE html>
            <html>
                <head>
                    <link rel="stylesheet" type="text/css" href="file://@TITLES_CSS_PATH@">
                    <link rel="stylesheet" type="text/css" href="file://@SIZES_CSS_PATH@">
                </head>
                <body>
                    <h1>Test H1</h1>
                    <span class="account_details">
                        Account details
                    </span>
                </body>
            </html>
HTML;

        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css') . '/titles.css';
        $html = str_replace('@TITLES_CSS_PATH@', $cssPath, $html);
        $cssPath = realpath(__DIR__ . '/../../Resources/assets/css') . '/sizes.css';
        $html = str_replace('@SIZES_CSS_PATH@', $cssPath, $html);

        $transformation = new CSSInlineTransformation();

        $transformedHtml = $transformation->apply($html, []);
        $this->assertNotEquals($html, $transformedHtml);
    }

    /**
     * @param DOMNode $node
     * @param array $expectedStyle
     */
    private function assertStyle(DOMNode $node, array $expectedStyle)
    {
        $nodeStyle = $this->getNodeStyle($node);
        $this->assertEquals($expectedStyle, $nodeStyle);
    }

    /**
     * @param DOMNode $node
     *
     * @return array
     */
    private function getNodeStyle(DOMNode $node)
    {
        if (!($styleAttr = $node->attributes->getNamedItem('style'))) {
            return [];
        }
        $style = [];
        $styleAttributes = explode(';', $styleAttr->nodeValue);
        foreach ($styleAttributes as $styleAttribute) {
            if (empty($styleAttribute)) {
                continue;
            }
            $parts = explode(':', $styleAttribute);
            $style[trim($parts[0])] = trim($parts[1]);
        }

        return $style;
    }

    /**
     * @param string $cssPath
     *
     * @return string
     */
    private function createSimpleHtml($cssPath)
    {
        $simpleHtml = <<<'HTML'
            <!DOCTYPE html>
            <html>
                <head>
                    <link rel="stylesheet" type="text/css" href="file://@CSS_PATH@">
                </head>
                <body>
                    <h1>Test H1</h1>
                    <span class="account_details">
                        Account details
                    </span>
                    <div class="promo_code" style="background-color: #ff0000">
                        Super Promo
                    </div>
                    <div class="promo_code">
                        Super Promo
                    </div>
                </body>
            </html>
HTML;

        return str_replace('@CSS_PATH@', $cssPath, $simpleHtml);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\PDF;

use Context;
use HTMLTemplate;
use Language;
use PDF;
use PDFGenerator;
use PHPUnit\Framework\TestCase;
use stdClass;

class PDFTest extends TestCase
{
    private const PAGE = '<!doctype html>';

    private ?Context $previousContext;

    protected function setUp(): void
    {
        $this->previousContext = Context::getContext();

        $language = $this->createMock(Language::class);
        $language->iso_code = 'en';
        $context = $this->createMock(Context::class);
        $context->language = $language;
        Context::setInstanceForTesting($context);
    }

    protected function tearDown(): void
    {
        Context::setInstanceForTesting($this->previousContext);
    }

    /**
     * @dataProvider outputsNotSentToTheBrowser
     */
    public function testRenderKeepsTheOutputBufferWhenNothingIsSentToTheBrowser(bool|string $display): void
    {
        $this->assertSame(self::PAGE, $this->getOutputBufferAfterRender($display));
    }

    public static function outputsNotSentToTheBrowser(): iterable
    {
        yield 'false' => [false];
        yield 'string' => ['S'];
        yield 'file' => ['F'];
    }

    /**
     * @dataProvider outputsSentToTheBrowser
     */
    public function testRenderCleansTheOutputBufferBeforeSendingToTheBrowser(bool|string $display): void
    {
        $this->assertSame('', $this->getOutputBufferAfterRender($display));
    }

    public static function outputsSentToTheBrowser(): iterable
    {
        yield 'true' => [true];
        yield 'download' => ['D'];
        yield 'inline' => ['I'];
        // PDFGenerator sends any other value inline
        yield 'other value' => ['FI'];
    }

    private function getOutputBufferAfterRender(bool|string $display): string
    {
        $renderer = $this->createMock(PDFGenerator::class);
        $renderer->expects($this->once())->method('render')->with('document.pdf', $display);

        $pdf = $this->getMockBuilder(PDF::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTemplateObject', 'getFilename'])
            ->getMock();
        $pdf->method('getTemplateObject')->willReturn($this->createMock(HTMLTemplate::class));
        $pdf->method('getFilename')->willReturn('document.pdf');
        $pdf->pdf_renderer = $renderer;
        $pdf->objects = [new stdClass()];

        ob_start();
        try {
            echo self::PAGE;
            $pdf->render($display);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}

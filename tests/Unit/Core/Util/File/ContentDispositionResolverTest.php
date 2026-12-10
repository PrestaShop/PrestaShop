<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util\File;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Util\File\ContentDispositionResolver;

class ContentDispositionResolverTest extends TestCase
{
    #[DataProvider('getMimeTypes')]
    public function testResolve(string $mimeType, string $expectedDisposition): void
    {
        $this->assertSame($expectedDisposition, ContentDispositionResolver::resolve($mimeType));
    }

    public static function getMimeTypes(): iterable
    {
        yield 'pdf' => ['application/pdf', 'inline'];
        yield 'jpeg' => ['image/jpeg', 'inline'];
        yield 'png' => ['image/png', 'inline'];
        yield 'plain text' => ['text/plain', 'inline'];
        yield 'plain text with charset' => ['text/plain; charset=utf-8', 'inline'];
        yield 'uppercase' => ['Application/PDF', 'inline'];
        yield 'audio' => ['audio/mpeg', 'inline'];
        yield 'video' => ['video/mp4', 'inline'];
        yield 'svg' => ['image/svg+xml', 'attachment'];
        yield 'html' => ['text/html', 'attachment'];
        yield 'xhtml' => ['application/xhtml+xml', 'attachment'];
        yield 'xml' => ['text/xml', 'attachment'];
        yield 'javascript' => ['text/javascript', 'attachment'];
        yield 'zip' => ['application/zip', 'attachment'];
        yield 'word' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'attachment'];
        yield 'empty' => ['', 'attachment'];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Http;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Http\ContentDisposition;

class ContentDispositionTest extends TestCase
{
    /**
     * @dataProvider attachmentProvider
     */
    public function testAttachment(string $fileName, string $expected): void
    {
        $this->assertSame($expected, ContentDisposition::attachment($fileName));
    }

    public function testAttachmentKeepsTheNameOutsideLatin1(): void
    {
        $disposition = ContentDisposition::attachment('Отчёт.pdf');

        // The transliteration of the ASCII fallback depends on the intl extension
        $this->assertMatchesRegularExpression('/^attachment; filename=[\x20-\x7e]+; /', $disposition);
        $this->assertStringEndsWith("; filename*=utf-8''%D0%9E%D1%82%D1%87%D1%91%D1%82.pdf", $disposition);
    }

    public static function attachmentProvider(): iterable
    {
        yield 'ascii' => ['report.pdf', 'attachment; filename=report.pdf'];
        yield 'latin-1' => ['Équipe été.pdf', 'attachment; filename="Equipe ete.pdf"; filename*=utf-8\'\'%C3%89quipe%20%C3%A9t%C3%A9.pdf'];
        yield 'path separators' => ['a/b\\c.pdf', 'attachment; filename=a_b_c.pdf'];
        yield 'quote and percent' => ['say "hi" 100%.txt', 'attachment; filename="say _hi_ 100_.txt"; filename*=utf-8\'\'say%20%22hi%22%20100%25.txt'];
    }
}

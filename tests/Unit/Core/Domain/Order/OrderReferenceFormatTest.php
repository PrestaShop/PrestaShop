<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Order;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Order\OrderReferenceFormat;

class OrderReferenceFormatTest extends TestCase
{
    /** @dataProvider provideFormats */
    public function testFormatValidation(string $format, bool $valid): void
    {
        self::assertSame($valid, OrderReferenceFormat::isValid($format));
    }

    /** @return array<string, array{string, bool}> */
    public static function provideFormats(): array
    {
        return [
            'fixed prefix and year' => ['1YYNNNNN', true],
            'four random characters' => ['NLYYYYNL', true],
            'three random characters' => ['YYYYNLN', false],
            'maximum length' => [str_repeat('0', 251) . 'NNLL', true],
            'too long' => [str_repeat('L', 256), false],
            'empty' => ['', false],
            'partial year' => ['YYYNNNN', false],
            'partial month' => ['MNNNN', false],
            'partial day' => ['DNNNN', false],
            'separator' => ['YY-NNNN', false],
            'lowercase' => ['NNNNl', false],
            'surrounding spaces' => [' NNNN ', false],
        ];
    }

    /** @dataProvider provideReferencePatterns */
    public function testGenerate(string $format, string $pattern): void
    {
        self::assertMatchesRegularExpression($pattern, OrderReferenceFormat::generate($format, new DateTimeImmutable('2026-03-05')));
    }

    /** @return array<string, array{string, string}> */
    public static function provideReferencePatterns(): array
    {
        return [
            'default format' => [OrderReferenceFormat::DEFAULT_FORMAT, '/^[A-Z]{9}$/D'],
            'numeric payment reference' => ['1YYNNNNN', '/^126[0-9]{5}$/D'],
            'date and mixed random characters' => ['YYYYMMDDYYNLNL', '/^2026030526[0-9][A-Z][0-9][A-Z]$/D'],
            'leading random digit' => ['NNNN', '/^[1-9][0-9]{3}$/D'],
            'leading fixed zero' => ['0NNLL', '/^0[0-9]{2}[A-Z]{2}$/D'],
        ];
    }

    public function testGenerateWithInvalidFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OrderReferenceFormat::generate('INVALID', new DateTimeImmutable());
    }
}

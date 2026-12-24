<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Product\SpecificPrice\Command;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\AddSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\FixedPrice;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\InitialPrice;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;

class AddSpecificPriceCommandTest extends TestCase
{
    /**
     * @dataProvider getDecimalValues
     */
    public function testDecimalValues(string|DecimalNumber $reductionValue, string|DecimalNumber $fixedPrice, string $expectedReduction, ?string $expectedFixedPrice): void
    {
        $command = new AddSpecificPriceCommand(
            1,
            Reduction::TYPE_AMOUNT,
            $reductionValue,
            true,
            $fixedPrice,
            1,
            new DateTimeImmutable('2026-01-01 00:00:00'),
            new DateTimeImmutable('2026-12-31 23:59:59')
        );

        $this->assertTrue($command->getReduction()->getValue()->equals(new DecimalNumber($expectedReduction)));
        if (null === $expectedFixedPrice) {
            $this->assertInstanceOf(InitialPrice::class, $command->getFixedPrice());
        } else {
            $this->assertInstanceOf(FixedPrice::class, $command->getFixedPrice());
            $this->assertTrue($command->getFixedPrice()->getValue()->equals(new DecimalNumber($expectedFixedPrice)));
        }
    }

    public static function getDecimalValues(): iterable
    {
        yield 'strings' => ['10.5', '42.99', '10.5', '42.99'];
        yield 'decimal numbers' => [new DecimalNumber('10.5'), new DecimalNumber('42.99'), '10.5', '42.99'];
        yield 'initial price as a string' => ['10.5', '-1', '10.5', null];
        yield 'initial price as a decimal number' => [new DecimalNumber('10.5'), new DecimalNumber('-1'), '10.5', null];
    }
}

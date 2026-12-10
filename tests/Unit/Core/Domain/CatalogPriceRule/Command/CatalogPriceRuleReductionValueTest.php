<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\CatalogPriceRule\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\AddCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\EditCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\Exception\DomainConstraintException;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;

final class CatalogPriceRuleReductionValueTest extends TestCase
{
    #[DataProvider('provideReductionValues')]
    public function testAddCommandTakesTheReductionValueAsADecimalNumber(string $value, string $expected): void
    {
        $command = new AddCatalogPriceRuleCommand('rule', 1, 1, 1, 1, Reduction::TYPE_PERCENTAGE, new DecimalNumber($value), 1, true, -1);

        $this->assertSame(Reduction::TYPE_PERCENTAGE, $command->getReduction()->getType());
        $this->assertSame($expected, (string) $command->getReduction()->getValue());
    }

    #[DataProvider('provideReductionValues')]
    public function testEditCommandTakesTheReductionValueAsADecimalNumber(string $value, string $expected): void
    {
        $command = new EditCatalogPriceRuleCommand(1);
        $command->setReduction(Reduction::TYPE_AMOUNT, new DecimalNumber($value));

        $this->assertSame(Reduction::TYPE_AMOUNT, $command->getReduction()->getType());
        $this->assertSame($expected, (string) $command->getReduction()->getValue());
    }

    #[DataProvider('provideInvalidReductions')]
    public function testAddCommandStillRefusesAnInvalidReduction(string $type, string $value, int $expectedCode): void
    {
        $this->expectException(DomainConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        new AddCatalogPriceRuleCommand('rule', 1, 1, 1, 1, $type, new DecimalNumber($value), 1, true, -1);
    }

    #[DataProvider('provideInvalidReductions')]
    public function testEditCommandStillRefusesAnInvalidReduction(string $type, string $value, int $expectedCode): void
    {
        $this->expectException(DomainConstraintException::class);
        $this->expectExceptionCode($expectedCode);

        (new EditCatalogPriceRuleCommand(1))->setReduction($type, new DecimalNumber($value));
    }

    public static function provideReductionValues(): iterable
    {
        yield 'integer' => ['15', '15'];
        yield 'decimal' => ['15.5', '15.5'];
        yield 'trailing zeros' => ['15.000000', '15'];
    }

    public static function provideInvalidReductions(): iterable
    {
        yield 'negative amount' => [Reduction::TYPE_AMOUNT, '-5', DomainConstraintException::INVALID_REDUCTION_AMOUNT];
        yield 'percentage above 100' => [Reduction::TYPE_PERCENTAGE, '101', DomainConstraintException::INVALID_REDUCTION_PERCENTAGE];
    }
}

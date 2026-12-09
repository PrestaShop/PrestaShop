<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\CatalogPriceRule\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\AddCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\EditCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;

final class CatalogPriceRuleReductionValueTest extends TestCase
{
    #[DataProvider('provideReductionValues')]
    public function testAddCommandAcceptsTheReductionValue(string|int|float $value, string $expected): void
    {
        $command = new AddCatalogPriceRuleCommand('rule', 1, 1, 1, 1, Reduction::TYPE_PERCENTAGE, $value, 1, true, -1);

        $this->assertSame(Reduction::TYPE_PERCENTAGE, $command->getReduction()->getType());
        $this->assertSame($expected, (string) $command->getReduction()->getValue());
    }

    #[DataProvider('provideReductionValues')]
    public function testEditCommandAcceptsTheReductionValue(string|int|float $value, string $expected): void
    {
        $command = new EditCatalogPriceRuleCommand(1);
        $command->setReduction(Reduction::TYPE_AMOUNT, $value);

        $this->assertSame(Reduction::TYPE_AMOUNT, $command->getReduction()->getType());
        $this->assertSame($expected, (string) $command->getReduction()->getValue());
    }

    public static function provideReductionValues(): iterable
    {
        yield 'string' => ['15', '15'];
        yield 'integer' => [15, '15'];
        yield 'float' => [15.5, '15.5'];
        yield 'float without decimals' => [15.0, '15'];
    }
}

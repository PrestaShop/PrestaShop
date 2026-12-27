<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;

class BusinessEntityIdentifierDataTest extends TestCase
{
    public function testItExposesTheIdentifierTypeAndValue(): void
    {
        $identifier = new BusinessEntityIdentifierData(4, 'FR12345678901');

        $this->assertSame(4, $identifier->getBusinessIdentifierId());
        $this->assertSame('FR12345678901', $identifier->getValue());
    }

    #[DataProvider('getPaddedValues')]
    public function testItTrimsTheValueAndKeepsItsInnerSpaces(string $value, string $expectedValue): void
    {
        $this->assertSame($expectedValue, (new BusinessEntityIdentifierData(4, $value))->getValue());
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function getPaddedValues(): iterable
    {
        yield 'leading space' => [' FR12345678901', 'FR12345678901'];
        yield 'trailing tab and newline' => ["FR12345678901\t\n", 'FR12345678901'];
        yield 'inner spaces' => ['  123 456 789  ', '123 456 789'];
    }

    public function testItMeasuresTheLengthOfTheTrimmedValue(): void
    {
        $value = str_repeat('a', BusinessEntityIdentifierData::MAX_VALUE_LENGTH);

        $this->assertSame($value, (new BusinessEntityIdentifierData(4, ' ' . $value . ' '))->getValue());
    }

    #[DataProvider('getInvalidIdentifierIds')]
    public function testItRejectsAnIdentifierTypeThatIsNotAPositiveInteger(int $businessIdentifierId): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::INVALID_ID);

        new BusinessEntityIdentifierData($businessIdentifierId, 'FR12345678901');
    }

    /**
     * @return iterable<array{int}>
     */
    public static function getInvalidIdentifierIds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[DataProvider('getBlankValues')]
    public function testItRejectsABlankValue(string $value): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::EMPTY_VALUE);

        new BusinessEntityIdentifierData(4, $value);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function getBlankValues(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces only' => ['   '];
        yield 'tab and newline' => ["\t\n"];
    }

    public function testItRejectsAValueLongerThanTheColumn(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::TOO_LONG_VALUE);

        new BusinessEntityIdentifierData(4, str_repeat('a', BusinessEntityIdentifierData::MAX_VALUE_LENGTH + 1));
    }

    public function testItAcceptsAValueExactlyAtTheLimit(): void
    {
        $value = str_repeat('a', BusinessEntityIdentifierData::MAX_VALUE_LENGTH);

        $this->assertSame($value, (new BusinessEntityIdentifierData(4, $value))->getValue());
    }

    public function testItMeasuresTheLengthInCharactersNotBytes(): void
    {
        $value = str_repeat('é', BusinessEntityIdentifierData::MAX_VALUE_LENGTH);

        $this->assertSame($value, (new BusinessEntityIdentifierData(4, $value))->getValue());
    }
}

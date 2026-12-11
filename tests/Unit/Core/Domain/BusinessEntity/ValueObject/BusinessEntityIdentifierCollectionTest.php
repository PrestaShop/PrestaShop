<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\ValueObject;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;

class BusinessEntityIdentifierCollectionTest extends TestCase
{
    public function testItBuildsAnIdentifierFromEachSubmittedArray(): void
    {
        $collection = new BusinessEntityIdentifierCollection([
            ['businessIdentifierId' => 4, 'value' => 'FR12345678901'],
            ['businessIdentifierId' => 11, 'value' => '12345678900012'],
        ]);

        $this->assertEquals(
            [new BusinessEntityIdentifierData(4, 'FR12345678901'), new BusinessEntityIdentifierData(11, '12345678900012')],
            $collection->toArray()
        );
    }

    public function testItRejectsAnInvalidIdentifier(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::EMPTY_VALUE);

        new BusinessEntityIdentifierCollection([['businessIdentifierId' => 4, 'value' => ' ']]);
    }

    public function testItRejectsAnEmptyCollection(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::MISSING_IDENTIFIER);

        new BusinessEntityIdentifierCollection([]);
    }

    public function testItRejectsTheSameIdentifierTypeTwice(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::DUPLICATE_IDENTIFIER_TYPE);

        new BusinessEntityIdentifierCollection([
            ['businessIdentifierId' => 4, 'value' => 'FR11111111111'],
            ['businessIdentifierId' => 4, 'value' => 'FR22222222222'],
        ]);
    }

    public function testItAcceptsTheSameValueUnderTwoDifferentTypes(): void
    {
        $collection = new BusinessEntityIdentifierCollection([
            ['businessIdentifierId' => 4, 'value' => 'SAME'],
            ['businessIdentifierId' => 11, 'value' => 'SAME'],
        ]);

        $this->assertCount(2, $collection->toArray());
    }

    public function testItReindexesTheSubmittedIdentifiers(): void
    {
        $collection = new BusinessEntityIdentifierCollection([
            2 => ['businessIdentifierId' => 4, 'value' => 'FR12345678901'],
            7 => ['businessIdentifierId' => 11, 'value' => '12345678900012'],
        ]);

        $this->assertSame([0, 1], array_keys($collection->toArray()));
    }
}

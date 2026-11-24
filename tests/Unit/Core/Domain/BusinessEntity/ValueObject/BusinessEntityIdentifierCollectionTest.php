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
    public function testItKeepsTheSubmittedIdentifiers(): void
    {
        $vat = new BusinessEntityIdentifierData(4, 'FR12345678901');
        $siret = new BusinessEntityIdentifierData(11, '12345678900012');

        $collection = new BusinessEntityIdentifierCollection([$vat, $siret]);

        $this->assertSame([$vat, $siret], $collection->toArray());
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
            new BusinessEntityIdentifierData(4, 'FR11111111111'),
            new BusinessEntityIdentifierData(4, 'FR22222222222'),
        ]);
    }

    public function testItAcceptsTheSameValueUnderTwoDifferentTypes(): void
    {
        $collection = new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(4, 'SAME'),
            new BusinessEntityIdentifierData(11, 'SAME'),
        ]);

        $this->assertCount(2, $collection->toArray());
    }

    public function testItReindexesTheSubmittedIdentifiers(): void
    {
        $identifiers = [
            2 => new BusinessEntityIdentifierData(4, 'FR12345678901'),
            7 => new BusinessEntityIdentifierData(11, '12345678900012'),
        ];

        $collection = new BusinessEntityIdentifierCollection($identifiers);

        $this->assertSame([0, 1], array_keys($collection->toArray()));
    }
}

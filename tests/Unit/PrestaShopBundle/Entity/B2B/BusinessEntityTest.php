<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Entity\B2B;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;

class BusinessEntityTest extends TestCase
{
    public function testIdentifierValuesAreIndexedAndOrderedByType(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, 7, '12345678900099');
        $this->attach($businessEntity, 4, 'FR12345678901');

        $this->assertSame([4 => 'FR12345678901', 7 => '12345678900099'], $businessEntity->getIdentifierValues());
    }

    public function testAnIdentifierWhoseTypeWasDeletedIsKept(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, 4, 'FR12345678901');
        $this->attach($businessEntity, 9, 'RETIRED-1', true);

        $this->assertSame([4 => 'FR12345678901', 9 => 'RETIRED-1'], $businessEntity->getIdentifierValues());
    }

    private function attach(BusinessEntity $businessEntity, int $businessIdentifierId, string $value, bool $deleted = false): void
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($businessIdentifierId);
        $businessIdentifier->method('isDeleted')->willReturn($deleted);

        $businessEntityIdentifier = new BusinessEntityIdentifier();
        $businessEntityIdentifier->setBusinessIdentifier($businessIdentifier);
        $businessEntityIdentifier->setValue($value);

        $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);
    }
}

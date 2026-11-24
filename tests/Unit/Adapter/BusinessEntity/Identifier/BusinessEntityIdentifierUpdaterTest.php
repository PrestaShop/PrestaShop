<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\Identifier;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;

class BusinessEntityIdentifierUpdaterTest extends TestCase
{
    private const VAT_ID = 4;
    private const SIRET_ID = 11;
    private const DUNS_ID = 15;

    public function testItAttachesEveryIdentifierOfANewEntity(): void
    {
        $businessEntity = new BusinessEntity();

        $this->buildUpdater([self::VAT_ID, self::SIRET_ID])->update($businessEntity, new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
            new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
        ]));

        $this->assertSame(
            [self::VAT_ID => 'FR12345678901', self::SIRET_ID => '12345678900012'],
            $this->readAttached($businessEntity)
        );
    }

    public function testItUpdatesTheValueOfAnAlreadyAttachedIdentifierWithoutReplacingTheRow(): void
    {
        $businessEntity = new BusinessEntity();
        $existingRow = $this->attach($businessEntity, self::VAT_ID, 'FR00000000000');

        $this->buildUpdater([self::VAT_ID])->update($businessEntity, new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
        ]));

        $this->assertSame([self::VAT_ID => 'FR12345678901'], $this->readAttached($businessEntity));
        $this->assertSame($existingRow, $businessEntity->getBusinessEntityIdentifiers()->first());
    }

    public function testItDetachesAnIdentifierLeftOutOfTheSubmission(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, self::VAT_ID, 'FR12345678901');
        $this->attach($businessEntity, self::SIRET_ID, '12345678900012');

        $this->buildUpdater([self::VAT_ID])->update($businessEntity, new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
        ]));

        $this->assertSame([self::VAT_ID => 'FR12345678901'], $this->readAttached($businessEntity));
    }

    public function testItAddsUpdatesAndDetachesInASingleSubmission(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, self::VAT_ID, 'FR00000000000');
        $this->attach($businessEntity, self::SIRET_ID, '12345678900012');

        $this->buildUpdater([self::VAT_ID, self::DUNS_ID])->update($businessEntity, new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
            new BusinessEntityIdentifierData(self::DUNS_ID, '12-345-6789'),
        ]));

        $this->assertSame(
            [self::VAT_ID => 'FR12345678901', self::DUNS_ID => '12-345-6789'],
            $this->readAttached($businessEntity)
        );
    }

    public function testItThrowsWhenASubmittedIdentifierTypeDoesNotExist(): void
    {
        $this->expectException(BusinessIdentifierNotFoundException::class);
        $this->expectExceptionMessage(sprintf('Business identifier with id %d was not found.', self::SIRET_ID));

        $this->buildUpdater([self::VAT_ID])->update(new BusinessEntity(), new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
            new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
        ]));
    }

    public function testItDoesNotNeedToResolveATypeThatIsAlreadyAttached(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attach($businessEntity, self::VAT_ID, 'FR00000000000');

        $this->buildUpdater([])->update($businessEntity, new BusinessEntityIdentifierCollection([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
        ]));

        $this->assertSame([self::VAT_ID => 'FR12345678901'], $this->readAttached($businessEntity));
    }

    public function testItReadsTheSubmittedValuesSortedByIdentifierType(): void
    {
        $this->assertSame(
            [self::VAT_ID, self::SIRET_ID],
            array_keys($this->buildUpdater([])->extractSubmittedValues(new BusinessEntityIdentifierCollection([
                new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
                new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
            ])))
        );
    }

    /**
     * @param array<int> $resolvableIdentifierIds
     */
    private function buildUpdater(array $resolvableIdentifierIds): BusinessEntityIdentifierUpdater
    {
        $businessIdentifiers = [];
        foreach ($resolvableIdentifierIds as $businessIdentifierId) {
            $businessIdentifiers[$businessIdentifierId] = $this->buildBusinessIdentifier($businessIdentifierId);
        }

        $repository = $this->createMock(BusinessIdentifierRepository::class);
        $repository->method('findByIdsIndexedById')->willReturn($businessIdentifiers);

        return new BusinessEntityIdentifierUpdater($repository);
    }

    private function buildBusinessIdentifier(int $businessIdentifierId): BusinessIdentifier
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($businessIdentifierId);

        return $businessIdentifier;
    }

    private function attach(BusinessEntity $businessEntity, int $businessIdentifierId, string $value): BusinessEntityIdentifier
    {
        $businessEntityIdentifier = new BusinessEntityIdentifier();
        $businessEntityIdentifier->setBusinessIdentifier($this->buildBusinessIdentifier($businessIdentifierId));
        $businessEntityIdentifier->setValue($value);
        $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);

        return $businessEntityIdentifier;
    }

    /**
     * @return array<int, string>
     */
    private function readAttached(BusinessEntity $businessEntity): array
    {
        $attached = [];
        foreach ($businessEntity->getBusinessEntityIdentifiers() as $businessEntityIdentifier) {
            $attached[$businessEntityIdentifier->getBusinessIdentifier()->getId()] = $businessEntityIdentifier->getValue();
        }

        return $attached;
    }
}

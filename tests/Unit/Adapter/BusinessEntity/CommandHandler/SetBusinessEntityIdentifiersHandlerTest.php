<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\CommandHandler;

use DateTime;
use Doctrine\DBAL\Exception as DBALException;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\BusinessEntityAuditTrail;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler\SetBusinessEntityIdentifiersHandler;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Psr\Log\LoggerInterface;
use RuntimeException;

class SetBusinessEntityIdentifiersHandlerTest extends TestCase
{
    private const BUSINESS_ENTITY_ID = 7;
    private const SHOP_ID = 2;
    private const VAT_ID = 4;
    private const SIRET_ID = 11;

    public function testItSavesAndLogsTheIdentifiersWhenTheyChange(): void
    {
        $lastUpdate = new DateTime('2026-01-01 10:00:00');
        $businessEntity = $this->buildBusinessEntity([self::VAT_ID => 'FR00000000000', self::SIRET_ID => '12345678900012']);
        $businessEntity->setUpdatedAt($lastUpdate);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save')->with($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                'Business entity updated successfully {"identifiers":{'
                . '"old":{"4":"FR00000000000","11":"12345678900012"},'
                . '"new":{"4":"FR12345678901","11":"12345678900012"}}}',
                ['object_type' => 'BusinessEntity', 'object_id' => self::BUSINESS_ENTITY_ID, 'allow_duplicate' => true]
            );

        $this->buildHandler($repository, $logger)->handle($this->buildCommand([
            self::VAT_ID => 'FR12345678901',
            self::SIRET_ID => '12345678900012',
        ]));

        $this->assertSame([self::VAT_ID => 'FR12345678901', self::SIRET_ID => '12345678900012'], $businessEntity->getIdentifierValues());
        $this->assertNotSame($lastUpdate, $businessEntity->getUpdatedAt());
    }

    public function testItLeavesTheEntityUntouchedWhenTheIdentifiersAreResubmittedUnchanged(): void
    {
        $lastUpdate = new DateTime('2026-01-01 10:00:00');
        $businessEntity = $this->buildBusinessEntity([self::VAT_ID => 'FR12345678901', self::SIRET_ID => '12345678900012']);
        $businessEntity->setUpdatedAt($lastUpdate);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->never())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $this->buildHandler($repository, $logger)->handle($this->buildCommand([
            self::SIRET_ID => '12345678900012',
            self::VAT_ID => 'FR12345678901',
        ]));

        $this->assertSame($lastUpdate, $businessEntity->getUpdatedAt());
    }

    public function testAnUnknownIdentifierTypeIsNotSaved(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($this->buildBusinessEntity([self::VAT_ID => 'FR12345678901']));
        $repository->expects($this->never())->method('save');

        $this->expectException(BusinessIdentifierNotFoundException::class);

        $this->buildHandler($repository)->handle($this->buildCommand([
            self::VAT_ID => 'FR12345678901',
            self::SIRET_ID => '12345678900012',
        ]));
    }

    public function testItThrowsWhenTheBusinessEntityIsNotFound(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $this->expectException(BusinessEntityNotFoundException::class);

        $this->buildHandler($repository)->handle($this->buildCommand([self::VAT_ID => 'FR12345678901']));
    }

    public function testItLooksUpTheBusinessEntityInTheShopsOfTheConstraint(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())
            ->method('findById')
            ->with(self::BUSINESS_ENTITY_ID, [self::SHOP_ID])
            ->willReturn($this->buildBusinessEntity([self::VAT_ID => 'FR12345678901']));

        $this->buildHandler($repository)->handle($this->buildCommand([self::VAT_ID => 'FR12345678901']));
    }

    public function testItLooksUpTheBusinessEntityInEveryShopForAllShops(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())
            ->method('findById')
            ->with(self::BUSINESS_ENTITY_ID, null)
            ->willReturn($this->buildBusinessEntity([self::VAT_ID => 'FR12345678901']));

        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->expects($this->never())->method('resolveShopIds');

        $handler = new SetBusinessEntityIdentifiersHandler(
            $repository,
            $this->buildIdentifierUpdater(),
            $shopListResolver,
            new BusinessEntityAuditTrail($this->createMock(LoggerInterface::class))
        );
        $handler->handle(new SetBusinessEntityIdentifiersCommand(
            self::BUSINESS_ENTITY_ID,
            [['businessIdentifierId' => self::VAT_ID, 'value' => 'FR12345678901']],
            ShopConstraint::allShops()
        ));
    }

    public function testAPersistenceFailureIsTranslatedAndNotLogged(): void
    {
        $failure = new DBALException('Connection lost');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($this->buildBusinessEntity([self::VAT_ID => 'FR00000000000']));
        $repository->method('save')->willThrowException($failure);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        try {
            $this->buildHandler($repository, $logger)->handle($this->buildCommand([self::VAT_ID => 'FR12345678901']));
            $this->fail(sprintf('A %s should have been thrown.', CannotUpdateBusinessEntityException::class));
        } catch (CannotUpdateBusinessEntityException $e) {
            $this->assertSame($failure, $e->getPrevious());
        }
    }

    public function testAFailingAuditTrailWriteLeavesTheUpdateSuccessful(): void
    {
        $businessEntity = $this->buildBusinessEntity([self::VAT_ID => 'FR00000000000']);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('info')->willThrowException(new RuntimeException('Log table locked'));

        $this->buildHandler($repository, $logger)->handle($this->buildCommand([self::VAT_ID => 'FR12345678901']));

        $this->assertSame([self::VAT_ID => 'FR12345678901'], $businessEntity->getIdentifierValues());
    }

    /**
     * @param array<int, string> $values
     */
    private function buildCommand(array $values): SetBusinessEntityIdentifiersCommand
    {
        $identifiers = [];
        foreach ($values as $businessIdentifierId => $value) {
            $identifiers[] = ['businessIdentifierId' => $businessIdentifierId, 'value' => $value];
        }

        return new SetBusinessEntityIdentifiersCommand(self::BUSINESS_ENTITY_ID, $identifiers, ShopConstraint::shop(self::SHOP_ID));
    }

    private function buildHandler(BusinessEntityRepository $repository, ?LoggerInterface $logger = null): SetBusinessEntityIdentifiersHandler
    {
        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->method('resolveShopIds')
            ->with(ShopConstraint::shop(self::SHOP_ID))
            ->willReturn([self::SHOP_ID]);

        return new SetBusinessEntityIdentifiersHandler(
            $repository,
            $this->buildIdentifierUpdater(),
            $shopListResolver,
            new BusinessEntityAuditTrail($logger ?? $this->createMock(LoggerInterface::class))
        );
    }

    private function buildIdentifierUpdater(): BusinessEntityIdentifierUpdater
    {
        $businessIdentifierRepository = $this->createMock(BusinessIdentifierRepository::class);
        $businessIdentifierRepository->method('findByIdsIndexedById')->willReturn([]);

        return new BusinessEntityIdentifierUpdater($businessIdentifierRepository);
    }

    /**
     * @param array<int, string> $values
     */
    private function buildBusinessEntity(array $values): BusinessEntity
    {
        $businessEntity = new BusinessEntity();

        foreach ($values as $businessIdentifierId => $value) {
            $businessIdentifier = $this->createMock(BusinessIdentifier::class);
            $businessIdentifier->method('getId')->willReturn($businessIdentifierId);

            $businessEntityIdentifier = new BusinessEntityIdentifier();
            $businessEntityIdentifier->setBusinessIdentifier($businessIdentifier);
            $businessEntityIdentifier->setValue($value);
            $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);
        }

        return $businessEntity;
    }
}

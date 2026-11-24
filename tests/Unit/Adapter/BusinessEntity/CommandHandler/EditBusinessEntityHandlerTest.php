<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\CommandHandler;

use DateTime;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\Exception\ORMException;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler\EditBusinessEntityHandler;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\EditBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityIdentifier;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Psr\Log\LoggerInterface;
use Throwable;

class EditBusinessEntityHandlerTest extends TestCase
{
    private const SHOP_ID = 1;
    private const VAT_ID = 4;
    private const SIRET_ID = 11;

    public function testItUpdatesAllFieldsAndSaves(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())->method('findById')->with(7, [self::SHOP_ID])->willReturn($businessEntity);
        $repository->expects($this->once())->method('save')->with($businessEntity);

        $handler = $this->buildHandler($repository);
        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('New name')
            ->setLegalName('New legal')
            ->setExternalRef('NEW-REF')
            ->setDeliveryAuthorized(true)
            ->setStatus(BusinessEntityStatus::ACTIVE)
            ->setCustomerGroupId(9));

        $this->assertSame('New name', $businessEntity->getName());
        $this->assertSame('New legal', $businessEntity->getLegalName());
        $this->assertSame('NEW-REF', $businessEntity->getExternalRef());
        $this->assertTrue($businessEntity->isDeliveryAuthorized());
        $this->assertSame(BusinessEntityStatus::ACTIVE, $businessEntity->getStatus());
        $this->assertSame(9, $businessEntity->getIdCustomerGroup());
    }

    public function testItLogsOnlyModifiedFieldsAsJson(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                $this->callback(static function (string $message): bool {
                    return str_starts_with($message, 'Business entity updated successfully {')
                        && str_contains($message, '"name"')
                        && str_contains($message, '"status"')
                        && !str_contains($message, '"legal_name"')
                        && !str_contains($message, '"customer_group_id"');
                }),
                ['object_type' => 'BusinessEntity', 'object_id' => 7, 'allow_duplicate' => true],
            );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('New name')
            ->setLegalName('Old legal')
            ->setExternalRef('OLD-REF')
            ->setDeliveryAuthorized(false)
            ->setStatus(BusinessEntityStatus::ACTIVE)
            ->setCustomerGroupId(3));
    }

    /**
     * An entry naming no change cannot be told apart from a real one in ps_log, and the modal
     * preselects the status the entity already holds: submitting it unchanged is one click away.
     */
    public function testItWritesNoAuditEntryWhenNothingChanged(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('Old name')
            ->setLegalName('Old legal')
            ->setExternalRef('OLD-REF')
            ->setDeliveryAuthorized(false)
            ->setStatus(BusinessEntityStatus::PENDING)
            ->setCustomerGroupId(3));
    }

    public function testItLogsTheIdentifiersWhenTheyChange(): void
    {
        $businessEntity = $this->buildBusinessEntity();
        $this->attachIdentifier($businessEntity, self::VAT_ID, 'FR00000000000');
        $this->attachIdentifier($businessEntity, self::SIRET_ID, '12345678900012');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                'Business entity updated successfully {"identifiers":{'
                . '"old":{"4":"FR00000000000","11":"12345678900012"},'
                . '"new":{"4":"FR12345678901","11":"12345678900012"}}}',
                $this->anything()
            );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setIdentifiers([
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
            new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
        ]));
    }

    public function testItDoesNotLogIdentifiersResubmittedUnchanged(): void
    {
        $lastUpdate = new DateTime('2026-01-01 10:00:00');
        $businessEntity = $this->buildBusinessEntity();
        $businessEntity->setUpdatedAt($lastUpdate);
        $this->attachIdentifier($businessEntity, self::VAT_ID, 'FR12345678901');
        $this->attachIdentifier($businessEntity, self::SIRET_ID, '12345678900012');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setIdentifiers([
            new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
            new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
        ]));

        $this->assertSame($lastUpdate, $businessEntity->getUpdatedAt());
    }

    public function testAnUnknownIdentifierTypeLeavesTheEntityUntouched(): void
    {
        $businessEntity = $this->buildBusinessEntity();
        $this->attachIdentifier($businessEntity, self::VAT_ID, 'FR12345678901');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->never())->method('save');

        $handler = $this->buildHandler($repository);

        try {
            $handler->handle((new EditBusinessEntityCommand(7))
                ->setName('New name')
                ->setIdentifiers([
                    new BusinessEntityIdentifierData(self::VAT_ID, 'FR12345678901'),
                    new BusinessEntityIdentifierData(self::SIRET_ID, '12345678900012'),
                ]));
            $this->fail(sprintf('A %s should have been thrown.', BusinessIdentifierNotFoundException::class));
        } catch (BusinessIdentifierNotFoundException) {
            $this->assertSame('Old name', $businessEntity->getName());
        }
    }

    public function testItLooksUpWithoutShopScopeInAllShopContext(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isAllShopContext')->willReturn(true);
        $shopContext->expects($this->never())->method('getAssociatedShopIds');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())->method('findById')->with(7, null)->willReturn($businessEntity);

        $handler = $this->buildHandler($repository, null, $shopContext);
        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('New name')
            ->setLegalName('Old legal')
            ->setExternalRef('OLD-REF')
            ->setDeliveryAuthorized(false)
            ->setStatus(BusinessEntityStatus::PENDING)
            ->setCustomerGroupId(3));

        $this->assertSame('New name', $businessEntity->getName());
    }

    public function testItLogsEveryModifiedFieldWithItsOldAndNewValue(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                'Business entity updated successfully {'
                . '"name":{"old":"Old name","new":"New name"},'
                . '"legal_name":{"old":"Old legal","new":"New legal"},'
                . '"external_ref":{"old":"OLD-REF","new":"NEW-REF"},'
                . '"delivery_authorized":{"old":false,"new":true},'
                . '"status":{"old":"pending","new":"active"},'
                . '"customer_group_id":{"old":3,"new":9}}',
                ['object_type' => 'BusinessEntity', 'object_id' => 7, 'allow_duplicate' => true],
            );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('New name')
            ->setLegalName('New legal')
            ->setExternalRef('NEW-REF')
            ->setDeliveryAuthorized(true)
            ->setStatus(BusinessEntityStatus::ACTIVE)
            ->setCustomerGroupId(9));
    }

    public function testItThrowsWhenBusinessEntityNotFound(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $handler = $this->buildHandler($repository);

        $this->expectException(BusinessEntityNotFoundException::class);

        $handler->handle((new EditBusinessEntityCommand(7))
            ->setName('Name')
            ->setLegalName('Legal')
            ->setExternalRef(null)
            ->setDeliveryAuthorized(false)
            ->setStatus(BusinessEntityStatus::PENDING)
            ->setCustomerGroupId(3));
    }

    private function getIdentifierUpdater(): BusinessEntityIdentifierUpdater
    {
        $businessIdentifierRepository = $this->createMock(BusinessIdentifierRepository::class);
        $businessIdentifierRepository
            ->method('findByIdsIndexedById')
            ->willReturn([]);

        return new BusinessEntityIdentifierUpdater($businessIdentifierRepository);
    }

    private function getMockShopContext(): ShopContext
    {
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isAllShopContext')->willReturn(false);
        $shopContext->method('getAssociatedShopIds')->willReturn([self::SHOP_ID]);

        return $shopContext;
    }

    public function testItLeavesUnsetFieldsUntouched(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save')->with($businessEntity);

        $handler = $this->buildHandler($repository);
        $handler->handle((new EditBusinessEntityCommand(7))->setStatus(BusinessEntityStatus::ACTIVE));

        $this->assertSame(BusinessEntityStatus::ACTIVE, $businessEntity->getStatus());
        $this->assertSame('Old name', $businessEntity->getName());
        $this->assertSame('Old legal', $businessEntity->getLegalName());
        $this->assertSame('OLD-REF', $businessEntity->getExternalRef());
        $this->assertFalse($businessEntity->isDeliveryAuthorized());
        $this->assertSame(3, $businessEntity->getIdCustomerGroup());
    }

    public function testItLogsOnlyTheFieldsTheCommandActuallyCarries(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with(
            $this->callback(function (string $message): bool {
                return str_contains($message, '"status"')
                    && !str_contains($message, '"name"')
                    && !str_contains($message, '"customer_group_id"');
            }),
            $this->anything()
        );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setStatus(BusinessEntityStatus::ACTIVE));
    }

    public function testItClearsExternalRefWhenExplicitlySetToNull(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $handler = $this->buildHandler($repository);
        $handler->handle((new EditBusinessEntityCommand(7))->setExternalRef(null));

        $this->assertNull($businessEntity->getExternalRef());
    }

    public function testItKeepsAccentedValuesReadableInTheAuditTrail(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with(
            $this->stringContains('Sécurité Générale'),
            $this->anything()
        );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setName('Sécurité Générale'));
    }

    /**
     * The fixture starts with delivery_authorized = false, so every other test only ever proves
     * the false -> true direction. A guard that ignored `false` would stay green without this.
     */
    public function testItTurnsDeliveryAuthorizedBackOff(): void
    {
        $businessEntity = $this->buildBusinessEntity();
        $businessEntity->setDeliveryAuthorized(true);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info')->with(
            $this->stringContains('"delivery_authorized"'),
            $this->anything()
        );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setDeliveryAuthorized(false));

        $this->assertFalse($businessEntity->isDeliveryAuthorized());
    }

    /**
     * The sibling AddBusinessEntityHandler translates a persistence failure into a domain
     * exception, and BusinessEntitiesController::getErrorMessages() only maps domain exceptions:
     * a raw Doctrine exception would fall through to the generic "unexpected error" message.
     *
     * @dataProvider providePersistenceFailures
     */
    public function testItTranslatesAnyPersistenceFailureIntoADomainException(Throwable $failure): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->method('save')->willThrowException($failure);

        $handler = $this->buildHandler($repository);

        try {
            $handler->handle((new EditBusinessEntityCommand(7))->setName('New name'));
            $this->fail(sprintf('A %s should have been thrown.', CannotUpdateBusinessEntityException::class));
        } catch (CannotUpdateBusinessEntityException $e) {
            $this->assertSame($failure, $e->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function providePersistenceFailures(): iterable
    {
        yield 'ORM level' => [new ORMException('Deadlock found')];
        yield 'DBAL driver level' => [new DBALException('An exception occurred while executing a query')];
    }

    public function testItDoesNotWriteToTheAuditTrailWhenTheWriteFailed(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($this->buildBusinessEntity());
        $repository->method('save')->willThrowException(new DBALException('Connection lost'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger);

        $this->expectException(CannotUpdateBusinessEntityException::class);

        $handler->handle((new EditBusinessEntityCommand(7))->setName('New name'));
    }

    /**
     * The entity is saved by then, so failing the edit would tell the employee nothing changed and
     * invite a retry whose change set is empty: the old and new status would be lost for good.
     * There is nowhere to report the failure either, the application logger writing to the same
     * table through the legacy Monolog handler.
     */
    public function testAFailingAuditTrailWriteLeavesTheEditSuccessful(): void
    {
        $businessEntity = $this->buildBusinessEntity();

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->willThrowException(new DBALException('Connection lost while writing the log'));

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setStatus(BusinessEntityStatus::ACTIVE));

        $this->assertSame(BusinessEntityStatus::ACTIVE, $businessEntity->getStatus());
    }

    public function testAnUnencodableStoredValueDegradesTheAuditEntryInsteadOfFailingTheEdit(): void
    {
        $businessEntity = $this->buildBusinessEntity();
        $businessEntity->setName("Ancien nom \xB1\x31");

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('"name"'),
                    $this->stringContains('New name'),
                    $this->stringContains("\u{FFFD}")
                ),
                $this->anything()
            );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle((new EditBusinessEntityCommand(7))->setName('New name'));

        $this->assertSame('New name', $businessEntity->getName());
    }

    private function buildHandler(
        BusinessEntityRepository $repository,
        ?LoggerInterface $logger = null,
        ?ShopContext $shopContext = null,
    ): EditBusinessEntityHandler {
        return new EditBusinessEntityHandler(
            $repository,
            $this->getIdentifierUpdater(),
            $shopContext ?? $this->getMockShopContext(),
            $logger ?? $this->createMock(LoggerInterface::class),
        );
    }

    private function attachIdentifier(BusinessEntity $businessEntity, int $businessIdentifierId, string $value): void
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($businessIdentifierId);

        $businessEntityIdentifier = new BusinessEntityIdentifier();
        $businessEntityIdentifier->setBusinessIdentifier($businessIdentifier);
        $businessEntityIdentifier->setValue($value);
        $businessEntity->addBusinessEntityIdentifier($businessEntityIdentifier);
    }

    private function buildBusinessEntity(): BusinessEntity
    {
        $businessEntity = new BusinessEntity();
        $businessEntity->setName('Old name');
        $businessEntity->setLegalName('Old legal');
        $businessEntity->setExternalRef('OLD-REF');
        $businessEntity->setDeliveryAuthorized(false);
        $businessEntity->setStatus(BusinessEntityStatus::PENDING);
        $businessEntity->setIdCustomerGroup(3);

        return $businessEntity;
    }
}

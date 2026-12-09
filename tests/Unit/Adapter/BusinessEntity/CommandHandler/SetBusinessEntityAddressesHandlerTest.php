<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\CommandHandler;

use DateTime;
use Doctrine\DBAL\Exception as DBALException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Address\Repository\AddressRepository;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Address\BusinessEntityAddressUpdater;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\BusinessEntityAuditTrail;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler\SetBusinessEntityAddressesHandler;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityAddress;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use TypeError;

class SetBusinessEntityAddressesHandlerTest extends TestCase
{
    private const SHOP_ID = 1;

    public function testItLogsTheAddressesAndRefreshesTheUpdateDateWhenTheyChange(): void
    {
        $lastUpdate = new DateTime('2026-01-01 10:00:00');
        $businessEntity = new BusinessEntity();
        $businessEntity->setUpdatedAt($lastUpdate);
        $this->attachAddress($businessEntity, 5, AddressTypeEnum::BOTH, true);
        $this->attachAddress($businessEntity, 6, AddressTypeEnum::INVOICE, false);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())->method('findById')->with(7, [self::SHOP_ID])->willReturn($businessEntity);
        $repository->expects($this->once())->method('save')->with($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with(
                'Business entity updated successfully {"addresses":{'
                . '"old":[{"id_address":5,"address_type":"both","is_default":true},{"id_address":6,"address_type":"invoice","is_default":false}],'
                . '"new":[{"id_address":5,"address_type":"invoice","is_default":true}]}}',
                ['object_type' => 'BusinessEntity', 'object_id' => 7, 'allow_duplicate' => true],
            );

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle(new SetBusinessEntityAddressesCommand(7, false, [['addressId' => 5, 'default' => true]], [], ShopConstraint::shop(self::SHOP_ID)));

        $this->assertNotSame($lastUpdate, $businessEntity->getUpdatedAt());
    }

    public function testItNeitherSavesNorLogsAddressesResubmittedUnchanged(): void
    {
        $lastUpdate = new DateTime('2026-01-01 10:00:00');
        $businessEntity = new BusinessEntity();
        $businessEntity->setUpdatedAt($lastUpdate);
        $this->attachAddress($businessEntity, 5, AddressTypeEnum::BOTH, true);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->never())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger);
        $handler->handle(new SetBusinessEntityAddressesCommand(7, true, [['addressId' => 5, 'default' => true]], [], ShopConstraint::shop(self::SHOP_ID)));

        $this->assertSame($lastUpdate, $businessEntity->getUpdatedAt());
    }

    public function testItLooksUpWithoutShopScopeForAllShops(): void
    {
        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->expects($this->never())->method('resolveShopIds');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())->method('findById')->with(7, null)->willReturn(null);

        $handler = $this->buildHandler($repository, null, $shopListResolver);

        $this->expectException(BusinessEntityNotFoundException::class);

        $handler->handle(new SetBusinessEntityAddressesCommand(7, true, [['addressId' => 5, 'default' => true]], [], ShopConstraint::allShops()));
    }

    public function testAnAddressNotLinkedToTheEntityLeavesItUntouched(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attachAddress($businessEntity, 5, AddressTypeEnum::BOTH, true);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->never())->method('save');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger);

        $this->expectException(BusinessEntityAddressNotFoundException::class);

        $handler->handle(new SetBusinessEntityAddressesCommand(7, true, [['addressId' => 99, 'default' => true]], [], ShopConstraint::shop(self::SHOP_ID)));
    }

    public function testAFailedAddressCreationIsReportedAsSuch(): void
    {
        $failure = new CoreException('Failed to add new address');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn(new BusinessEntity());
        $repository->expects($this->never())->method('save');

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willThrowException($failure);

        $handler = $this->buildHandler($repository, null, null, $addressRepository);

        try {
            $handler->handle(new SetBusinessEntityAddressesCommand(7, true, [$this->buildBillingAddress()], [], ShopConstraint::shop(self::SHOP_ID)));
            $this->fail(sprintf('A %s should have been thrown.', UnableToCreateBusinessEntityAddress::class));
        } catch (UnableToCreateBusinessEntityAddress $e) {
            $this->assertSame($failure, $e->getPrevious());
        }
    }

    public function testAFailingAuditTrailWriteLeavesTheUpdateSuccessful(): void
    {
        $businessEntity = new BusinessEntity();
        $this->attachAddress($businessEntity, 5, AddressTypeEnum::BOTH, true);
        $this->attachAddress($businessEntity, 6, AddressTypeEnum::INVOICE, false);

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn($businessEntity);
        $repository->expects($this->once())->method('save')->with($businessEntity);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('info')->willThrowException(new RuntimeException('Log table locked'));

        $this->buildHandler($repository, $logger)->handle(
            new SetBusinessEntityAddressesCommand(7, false, [['addressId' => 5, 'default' => true]], [], ShopConstraint::shop(self::SHOP_ID))
        );

        $this->assertSame(
            [['id_address' => 5, 'address_type' => 'invoice', 'is_default' => true]],
            $businessEntity->getAddressValues()
        );
    }

    #[DataProvider('provideSaveFailures')]
    public function testItDeletesTheCreatedAddressesWhenTheSaveFails(Throwable $failure): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('findById')->willReturn(new BusinessEntity());
        $repository->method('save')->willThrowException($failure);

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willReturn(new AddressId(101));
        $addressRepository->expects($this->once())->method('delete')->with(new AddressId(101));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('info');

        $handler = $this->buildHandler($repository, $logger, null, $addressRepository);

        try {
            $handler->handle(new SetBusinessEntityAddressesCommand(7, true, [$this->buildBillingAddress()], [], ShopConstraint::shop(self::SHOP_ID)));
            $this->fail(sprintf('A %s should have been thrown.', CannotUpdateBusinessEntityException::class));
        } catch (CannotUpdateBusinessEntityException $e) {
            $this->assertSame($failure, $e->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function provideSaveFailures(): iterable
    {
        yield 'DBAL driver level' => [new DBALException('Connection lost')];
        yield 'PHP error' => [new TypeError('Unexpected value type')];
    }

    private function buildHandler(
        BusinessEntityRepository $repository,
        ?LoggerInterface $logger = null,
        ?ShopListResolverInterface $shopListResolver = null,
        ?AddressRepository $addressRepository = null,
    ): SetBusinessEntityAddressesHandler {
        return new SetBusinessEntityAddressesHandler(
            $repository,
            new BusinessEntityAddressUpdater(
                $addressRepository ?? $this->createMock(AddressRepository::class),
                $this->createMock(LoggerInterface::class),
            ),
            $shopListResolver ?? $this->getMockShopListResolver(),
            new BusinessEntityAuditTrail($logger ?? $this->createMock(LoggerInterface::class)),
        );
    }

    private function getMockShopListResolver(): ShopListResolverInterface
    {
        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->method('resolveShopIds')
            ->with(ShopConstraint::shop(self::SHOP_ID))
            ->willReturn([self::SHOP_ID]);

        return $shopListResolver;
    }

    private function attachAddress(BusinessEntity $businessEntity, int $addressId, AddressTypeEnum $addressType, bool $isDefault): void
    {
        $businessEntity->addBusinessEntityAddress((new BusinessEntityAddress())
            ->setAddressId($addressId)
            ->setAddressType($addressType)
            ->setIsDefault($isDefault));
    }

    /**
     * @return array{alias: string, address1: string, city: string, postcode: string, countryId: int, default: bool}
     */
    private function buildBillingAddress(): array
    {
        return ['alias' => 'Head office', 'address1' => 'a', 'city' => 'City', 'postcode' => '00000', 'countryId' => 8, 'default' => true];
    }
}

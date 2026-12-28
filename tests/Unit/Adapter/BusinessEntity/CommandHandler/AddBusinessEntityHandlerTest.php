<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\CommandHandler;

use Doctrine\DBAL\Exception as DBALException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Address\Repository\AddressRepository;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Address\BusinessEntityAddressUpdater;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\BusinessEntityAuditTrail;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler\AddBusinessEntityHandler;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotAddBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;
use Throwable;
use TypeError;

class AddBusinessEntityHandlerTest extends TestCase
{
    private const VAT_ID = 1;

    #[DataProvider('provideSaveFailures')]
    public function testItDeletesTheCreatedAddressesWhenTheSaveFails(Throwable $failure): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->method('save')->willThrowException($failure);

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willReturn(new AddressId(101));
        $addressRepository->expects($this->once())->method('delete')->with(new AddressId(101));

        try {
            $this->buildHandler($repository, $addressRepository)->handle($this->buildCommand());
            $this->fail(sprintf('A %s should have been thrown.', CannotAddBusinessEntityException::class));
        } catch (CannotAddBusinessEntityException $e) {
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

    public function testAFailedAddressCreationIsReportedOnceWithoutSaving(): void
    {
        $failure = new CoreException('Failed to add new address');

        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->never())->method('save');

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willThrowException($failure);

        try {
            $this->buildHandler($repository, $addressRepository)->handle($this->buildCommand());
            $this->fail(sprintf('A %s should have been thrown.', UnableToCreateBusinessEntityAddress::class));
        } catch (UnableToCreateBusinessEntityAddress $e) {
            $this->assertSame($failure, $e->getPrevious());
        }
    }

    public function testAFailedAuditLogDoesNotReportASavedEntityAsFailed(): void
    {
        $repository = $this->createMock(BusinessEntityRepository::class);
        $repository->expects($this->once())->method('save')->willReturnCallback(
            static function (BusinessEntity $businessEntity): int {
                (new ReflectionProperty(BusinessEntity::class, 'id'))->setValue($businessEntity, 42);

                return 42;
            }
        );

        $addressRepository = $this->createMock(AddressRepository::class);
        $addressRepository->method('add')->willReturn(new AddressId(101));
        $addressRepository->expects($this->never())->method('delete');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with('Business entity created successfully')
            ->willThrowException(new RuntimeException('ps_log is unwritable'));

        $businessEntityId = $this->buildHandler($repository, $addressRepository, $logger)->handle($this->buildCommand());

        $this->assertSame(42, $businessEntityId->getValue());
    }

    private function buildHandler(
        BusinessEntityRepository $repository,
        AddressRepository $addressRepository,
        ?LoggerInterface $logger = null,
    ): AddBusinessEntityHandler {
        $businessIdentifierRepository = $this->createMock(BusinessIdentifierRepository::class);
        $businessIdentifierRepository
            ->method('findByIdsIndexedById')
            ->willReturn([self::VAT_ID => $this->createMock(BusinessIdentifier::class)]);

        if (null === $logger) {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects($this->never())->method('info');
        }

        return new AddBusinessEntityHandler(
            $repository,
            new BusinessEntityIdentifierUpdater($businessIdentifierRepository),
            new BusinessEntityAddressUpdater($addressRepository, $this->createMock(LoggerInterface::class)),
            new BusinessEntityAuditTrail($logger),
        );
    }

    private function buildCommand(): AddBusinessEntityCommand
    {
        return new AddBusinessEntityCommand(
            'Atlas Global Trading',
            'Atlas Global Trading SAS',
            null,
            true,
            BusinessEntityStatus::ACTIVE,
            1,
            3,
            true,
            [['alias' => 'Head office', 'address1' => '1 Head St', 'city' => 'Paris', 'postcode' => '75001', 'countryId' => 8, 'default' => true]],
            [],
            [['businessIdentifierId' => self::VAT_ID, 'value' => 'FR32123456789']],
        );
    }
}

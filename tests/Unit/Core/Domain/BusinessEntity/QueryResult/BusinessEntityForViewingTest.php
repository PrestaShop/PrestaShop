<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\QueryResult;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\AddressForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\BusinessEntityForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\IdentifierForViewing;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;

class BusinessEntityForViewingTest extends TestCase
{
    public function testItExposesAllConstructorParamsViaGetters(): void
    {
        $invoice = [$this->buildAddress(1, AddressTypeEnum::INVOICE, true)];
        $delivery = [$this->buildAddress(2, AddressTypeEnum::DELIVERY, false)];
        $identifiers = [new IdentifierForViewing(7, 'VAT number', 'FR123')];

        $businessEntity = new BusinessEntityForViewing(
            10,
            'EXT-1',
            'Tan Emporium',
            'Tan Emporium SAS',
            true,
            BusinessEntityStatus::ACTIVE,
            'Active',
            new DateTimeImmutable('2026-01-01 10:00:00'),
            new DateTimeImmutable('2026-02-02 11:00:00'),
            3,
            2,
            5,
            'Customers B2B',
            $invoice,
            $delivery,
            $identifiers,
        );

        $this->assertSame(10, $businessEntity->getBusinessEntityId());
        $this->assertSame('EXT-1', $businessEntity->getExternalRef());
        $this->assertSame('Tan Emporium', $businessEntity->getName());
        $this->assertSame('Tan Emporium SAS', $businessEntity->getLegalName());
        $this->assertTrue($businessEntity->isDeliveryAuthorized());
        $this->assertSame(BusinessEntityStatus::ACTIVE, $businessEntity->getStatus());
        $this->assertSame('Active', $businessEntity->getStatusLabel());
        $this->assertSame('2026-01-01 10:00:00', $businessEntity->getCreatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-02 11:00:00', $businessEntity->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame(3, $businessEntity->getLinkedCustomersCount());
        $this->assertSame(2, $businessEntity->getAddressesCount());
        $this->assertSame(5, $businessEntity->getCustomerGroupId());
        $this->assertSame('Customers B2B', $businessEntity->getCustomerGroupName());
        $this->assertSame($invoice, $businessEntity->getInvoiceAddresses());
        $this->assertSame($delivery, $businessEntity->getDeliveryAddresses());
        $this->assertSame($identifiers, $businessEntity->getIdentifiers());
    }

    public function testItAcceptsNullableExternalRefAndLegalName(): void
    {
        $businessEntity = new BusinessEntityForViewing(
            10,
            null,
            'Tan Emporium',
            null,
            true,
            BusinessEntityStatus::ACTIVE,
            'Active',
            new DateTimeImmutable('2026-01-01 10:00:00'),
            new DateTimeImmutable('2026-02-02 11:00:00'),
            3,
            2,
            5,
            'Customers B2B',
            [],
            [],
            [],
        );

        $this->assertNull($businessEntity->getExternalRef());
        $this->assertNull($businessEntity->getLegalName());
    }

    #[DataProvider('provideNamesAndInitials')]
    public function testItDerivesUpToTwoUppercaseInitialsFromTheName(string $name, string $expected): void
    {
        $businessEntity = $this->buildBusinessEntity($name);

        $this->assertSame($expected, $businessEntity->getInitials());
    }

    public static function provideNamesAndInitials(): iterable
    {
        yield 'two words' => ['Tan Emporium', 'TE'];
        yield 'single word' => ['Acme', 'A'];
        yield 'more than two words keeps the first two' => ['Tan Emporium And Co', 'TE'];
        yield 'extra spaces are ignored' => ['  Tan   Emporium  ', 'TE'];
        yield 'already uppercase' => ['ACME CORP', 'AC'];
        yield 'multibyte name is uppercased safely' => ['éclair ölsen', 'ÉÖ'];
    }

    public function testItReportsAMissingInvoiceAddress(): void
    {
        $withoutInvoice = $this->buildBusinessEntity('Acme', true, [], [$this->buildAddress(2, AddressTypeEnum::DELIVERY, true)]);
        $withInvoice = $this->buildBusinessEntity('Acme', true, [$this->buildAddress(1, AddressTypeEnum::INVOICE, false)], []);

        $this->assertTrue($withoutInvoice->isMissingInvoiceAddress());
        $this->assertFalse($withInvoice->isMissingInvoiceAddress());
    }

    /**
     * @param AddressForViewing[] $deliveryAddresses
     */
    #[DataProvider('provideDefaultDeliveryAddressCases')]
    public function testItReportsAMissingDefaultDeliveryAddressOnlyWhenDeliveryIsAuthorized(
        bool $deliveryAuthorized,
        array $deliveryAddresses,
        bool $expected,
    ): void {
        $businessEntity = $this->buildBusinessEntity('Acme', $deliveryAuthorized, [], $deliveryAddresses);

        $this->assertSame($expected, $businessEntity->isMissingDefaultDeliveryAddress());
    }

    public static function provideDefaultDeliveryAddressCases(): iterable
    {
        $nonDefaultDelivery = new AddressForViewing(2, 'Warehouse', '1 Street', AddressTypeEnum::DELIVERY, false, 8);
        $defaultDelivery = new AddressForViewing(3, 'Store', '2 Street', AddressTypeEnum::DELIVERY, true, 8);
        $defaultBoth = new AddressForViewing(4, 'Head office', '3 Street', AddressTypeEnum::BOTH, true, 8);

        yield 'authorized without delivery address' => [true, [], true];
        yield 'authorized without default delivery address' => [true, [$nonDefaultDelivery], true];
        yield 'authorized with a default delivery address' => [true, [$nonDefaultDelivery, $defaultDelivery], false];
        yield 'authorized with a default both address' => [true, [$defaultBoth], false];
        yield 'not authorized without delivery address' => [false, [], false];
    }

    /**
     * @param AddressForViewing[] $invoiceAddresses
     * @param AddressForViewing[] $deliveryAddresses
     */
    private function buildBusinessEntity(
        string $name,
        bool $deliveryAuthorized = true,
        array $invoiceAddresses = [],
        array $deliveryAddresses = [],
    ): BusinessEntityForViewing {
        return new BusinessEntityForViewing(
            10,
            null,
            $name,
            null,
            $deliveryAuthorized,
            BusinessEntityStatus::ACTIVE,
            'Active',
            new DateTimeImmutable('2026-01-01 10:00:00'),
            new DateTimeImmutable('2026-02-02 11:00:00'),
            0,
            0,
            5,
            'Customers B2B',
            $invoiceAddresses,
            $deliveryAddresses,
            [],
        );
    }

    private function buildAddress(int $id, AddressTypeEnum $type, bool $isDefault): AddressForViewing
    {
        return new AddressForViewing(
            $id,
            'Alias',
            "Company\n1 Street\n75000 Paris\nFrance",
            $type,
            $isDefault,
            8,
        );
    }
}

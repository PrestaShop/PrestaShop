<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Carrier;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Adapter\Presenter\Object\ObjectPresenter;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarrierForEditing;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class CarrierDeliveryTypeTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['carrier', 'carrier_shop', 'carrier_lang', 'module_carrier'];

    private Connection $connection;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Carrier::resetStaticCache();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testNewCarrierHoldsUnspecifiedBeforeAnySave(): void
    {
        self::assertSame('unspecified', (new Carrier())->delivery_type);
    }

    public function testSaveWithoutDeliveryTypeStoresUnspecified(): void
    {
        $carrier = $this->createCarrier();

        self::assertSame('unspecified', $this->getStoredDeliveryType((int) $carrier->id));
    }

    #[DataProvider('getDeliveryTypes')]
    public function testRoundTripOfEachValue(string $deliveryType): void
    {
        $carrier = $this->createCarrier($deliveryType);

        self::assertSame($deliveryType, $this->getStoredDeliveryType((int) $carrier->id));
        self::assertSame($deliveryType, (new Carrier($carrier->id))->delivery_type);
    }

    public static function getDeliveryTypes(): iterable
    {
        foreach (DeliveryType::AVAILABLE_VALUES as $deliveryType) {
            yield $deliveryType => [$deliveryType];
        }
    }

    #[DataProvider('getInvalidValues')]
    public function testInvalidValueFailsValidation(string $deliveryType): void
    {
        $carrier = $this->createCarrier();
        $carrier->delivery_type = $deliveryType;

        self::assertStringContainsString('delivery_type', (string) $carrier->validateFields(false, true));
    }

    public static function getInvalidValues(): iterable
    {
        yield 'unknown value' => ['relay'];
        yield 'wrong case' => ['Address_Delivery'];
    }

    /**
     * The legacy webservice empties the fields that a PUT request omits, then validates and saves the object.
     */
    #[DataProvider('getEmptyValues')]
    public function testEmptyOrNullValueBecomesUnspecified(?string $emptyValue): void
    {
        $carrier = $this->createCarrier('pickup_point');
        $carrier->delivery_type = $emptyValue;

        self::assertTrue($carrier->validateFields(false, true));
        self::assertTrue($carrier->update());
        self::assertSame('unspecified', $this->getStoredDeliveryType((int) $carrier->id));
    }

    public static function getEmptyValues(): iterable
    {
        yield 'empty string' => [''];
        yield 'null' => [null];
    }

    public function testDuplicateObjectCopiesTheValue(): void
    {
        $carrier = $this->createCarrier('pickup_point');

        $duplicate = $carrier->duplicateObject();

        self::assertNotSame((int) $carrier->id, (int) $duplicate->id);
        self::assertSame('pickup_point', $this->getStoredDeliveryType((int) $duplicate->id));
    }

    public function testRawInsertWithoutTheColumnGivesTheColumnDefault(): void
    {
        $this->connection->insert(_DB_PREFIX_ . 'carrier', ['id_reference' => 0, 'name' => 'Raw carrier']);

        self::assertSame('unspecified', $this->getStoredDeliveryType((int) $this->connection->lastInsertId()));
    }

    /**
     * Each delivery option of the checkout merges the presented carrier, so this key reaches the front office.
     */
    public function testObjectPresenterHoldsTheDeliveryTypeKey(): void
    {
        $carrier = $this->createCarrier('pickup_point');

        self::assertSame('pickup_point', (new ObjectPresenter())->present($carrier)['delivery_type']);
    }

    public function testEditableCarrierReadsAnEmptyStoredValueAsUnspecified(): void
    {
        $carrier = $this->createCarrier('pickup_point');
        // An unknown ENUM value is stored as an empty string when the SQL mode is not strict.
        $this->connection->executeStatement("SET SESSION sql_mode = ''");
        $this->connection->update(_DB_PREFIX_ . 'carrier', ['delivery_type' => ''], ['id_carrier' => (int) $carrier->id]);
        self::assertSame('', $this->getStoredDeliveryType((int) $carrier->id));

        $editableCarrier = self::getContainer()->get('prestashop.core.query_bus')->handle(
            new GetCarrierForEditing((int) $carrier->id, ShopConstraint::allShops())
        );

        self::assertSame('unspecified', $editableCarrier->getDeliveryType());
    }

    private function createCarrier(?string $deliveryType = null): Carrier
    {
        $carrier = new Carrier();
        $carrier->name = 'Carrier name';
        $carrier->url = '';
        $carrier->active = true;
        $carrier->delay = [1 => 'Two days'];
        if (null !== $deliveryType) {
            $carrier->delivery_type = $deliveryType;
        }
        self::assertTrue($carrier->add());

        return $carrier;
    }

    private function getStoredDeliveryType(int $carrierId): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT delivery_type FROM ' . _DB_PREFIX_ . 'carrier WHERE id_carrier = :carrierId',
            ['carrierId' => $carrierId]
        );
    }
}

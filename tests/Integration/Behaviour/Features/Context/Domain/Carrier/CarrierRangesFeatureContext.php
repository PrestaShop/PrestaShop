<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain\Carrier;

use Behat\Gherkin\Node\TableNode;
use Carrier;
use Db;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\SetCarrierRangesCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarrierRanges;
use PrestaShop\PrestaShop\Core\Domain\Carrier\QueryResult\CarrierRangesCollection;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\ShippingMethod;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use RuntimeException;
use Shop;
use Tests\Integration\Behaviour\Features\Context\Domain\AbstractDomainFeatureContext;
use Zone;

class CarrierRangesFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @Then I set ranges for carrier :reference with specified properties for all shops:
     */
    public function setCarrierRangesAllShopsWithoutIdUpdate(string $reference, TableNode $node): void
    {
        $this->setCarrierRanges($reference, null, ShopConstraint::allShops(), $node);
    }

    /**
     * @Then I set ranges for carrier :reference with specified properties for all shops I get a new carrier referenced as :newReference:
     */
    public function setCarrierRangesAllShops(string $reference, string $newReference, TableNode $node): void
    {
        $this->setCarrierRanges($reference, $newReference, ShopConstraint::allShops(), $node);
    }

    /**
     * @Then I set ranges for carrier :reference with specified properties for shop :shopReference:
     */
    public function setCarrierRangesShopWithoutIdUpdate(string $reference, string $shopReference, TableNode $node): void
    {
        $this->setCarrierRanges($reference, null, $this->getShopConstraint($shopReference), $node);
    }

    /**
     * @Then I set ranges for carrier :reference called :newReference with specified properties for shop :shopReference:
     */
    public function setCarrierRangesShop(string $reference, string $newReference, string $shopReference, TableNode $node): void
    {
        $this->setCarrierRanges($reference, $newReference, $this->getShopConstraint($shopReference), $node);
    }

    /**
     * @Then carrier :reference should have the following ranges for all shops:
     */
    public function getCarrierRangesAllShops(string $reference, TableNode $node): void
    {
        $this->getCarrierRanges($reference, ShopConstraint::allShops(), $node);
    }

    /**
     * @Then carrier :reference should have the following ranges for shop :shop:
     */
    public function getCarrierRangesShop(string $reference, string $shopReference, TableNode $node): void
    {
        $this->getCarrierRanges($reference, $this->getShopConstraint($shopReference), $node);
    }

    /**
     * Only all shops is handled by the CQRS command, so the shop specific row is inserted directly. Like the ones added
     * by the legacy Carrier::addDeliveryPrice(), it has no value for the range type which is not used.
     *
     * @Given /^carrier "([^"]+)" has a delivery price "([^"]+)" of ([\d.]+) for shop "([^"]+)" in zone "([^"]+)" with a (price|weight) range from ([\d.]+) to ([\d.]+)$/
     */
    public function addShopDeliveryPrice(
        string $reference,
        string $deliveryReference,
        float $price,
        string $shopReference,
        string $zoneReference,
        string $rangeType,
        float $rangeFrom,
        float $rangeTo
    ): void {
        $carrierId = $this->referenceToId($reference);
        $shopId = $this->referenceToId($shopReference);
        $db = Db::getInstance();

        Assert::assertTrue($db->insert('range_' . $rangeType, [
            'id_carrier' => $carrierId,
            'delimiter1' => $rangeFrom,
            'delimiter2' => $rangeTo,
        ]));
        $rangeId = (int) $db->Insert_ID();

        Assert::assertTrue($db->insert('delivery', [
            'id_shop' => $shopId,
            'id_shop_group' => (int) Shop::getGroupFromShop($shopId),
            'id_carrier' => $carrierId,
            'id_range_price' => 'price' === $rangeType ? $rangeId : null,
            'id_range_weight' => 'weight' === $rangeType ? $rangeId : null,
            'id_zone' => $this->getZoneId($zoneReference),
            'price' => $price,
        ], true));
        $deliveryId = (int) $db->Insert_ID();

        $this->getSharedStorage()->set($deliveryReference, [
            'id_delivery' => $deliveryId,
            'range_type' => $rangeType,
            'row' => $this->getDeliveryWithRange($deliveryId, $rangeType),
        ]);
    }

    /**
     * @Then delivery price :deliveryReference and its range should be unchanged in database
     */
    public function assertDeliveryPriceIsUnchanged(string $deliveryReference): void
    {
        $delivery = $this->getSharedStorage()->get($deliveryReference);

        Assert::assertSame(
            $delivery['row'],
            $this->getDeliveryWithRange($delivery['id_delivery'], $delivery['range_type']),
            sprintf('Delivery price %s or its range was modified or deleted', $deliveryReference)
        );
    }

    /**
     * Expected ranges must be sorted by range_from, then range_to.
     *
     * @Then /^carrier "([^"]+)" should have exactly the following (price|weight) ranges in database:$/
     */
    public function assertRangesInDatabase(string $reference, string $rangeType, TableNode $node): void
    {
        $ranges = $this->selectRows(
            'SELECT delimiter1 AS range_from, delimiter2 AS range_to
            FROM ' . _DB_PREFIX_ . 'range_' . bqSQL($rangeType) . '
            WHERE id_carrier = ' . $this->referenceToId($reference) . '
            ORDER BY delimiter1, delimiter2'
        );

        Assert::assertSame(
            array_map(static fn (array $range): array => array_map('floatval', $range), $node->getColumnsHash()),
            array_map(static fn (array $range): array => array_map('floatval', $range), $ranges),
            sprintf('Unexpected %s ranges in database for carrier %s', $rangeType, $reference)
        );
    }

    /**
     * Expected prices must be sorted by zone, then range_from, then range_to.
     *
     * @Then carrier :reference should have exactly the following delivery prices for all shops in database:
     */
    public function assertAllShopsDeliveryPricesInDatabase(string $reference, TableNode $node): void
    {
        $carrierId = $this->referenceToId($reference);
        $isBilledByWeight = ShippingMethod::BY_WEIGHT === (int) (new Carrier($carrierId))->shipping_method;
        $rangeTable = $isBilledByWeight ? 'range_weight' : 'range_price';

        $deliveryPrices = $this->selectRows(
            'SELECT d.id_zone, r.delimiter1 AS range_from, r.delimiter2 AS range_to, d.price AS range_price
            FROM ' . _DB_PREFIX_ . 'delivery d
            LEFT JOIN ' . _DB_PREFIX_ . $rangeTable . ' r ON r.id_' . $rangeTable . ' = d.id_' . $rangeTable . '
            WHERE d.id_carrier = ' . $carrierId . ' AND d.id_shop IS NULL AND d.id_shop_group IS NULL
            ORDER BY d.id_zone, r.delimiter1, r.delimiter2'
        );

        $expectedDeliveryPrices = [];
        foreach ($node->getColumnsHash() as $row) {
            $row['id_zone'] = $this->getZoneId($row['id_zone']);
            $expectedDeliveryPrices[] = array_map('floatval', $row);
        }

        Assert::assertSame(
            $expectedDeliveryPrices,
            array_map(static fn (array $row): array => array_map('floatval', $row), $deliveryPrices),
            sprintf('Unexpected delivery prices for all shops in database for carrier %s', $reference)
        );
    }

    /**
     * @Given I save the ranges and delivery prices in database of carrier :reference as :snapshotReference
     */
    public function saveRangesAndDeliveryPrices(string $reference, string $snapshotReference): void
    {
        $this->getSharedStorage()->set($snapshotReference, $this->getRangesAndDeliveryPrices($reference));
    }

    /**
     * @Then the ranges and delivery prices in database of carrier :reference should be identical to :snapshotReference
     */
    public function assertRangesAndDeliveryPricesAreIdentical(string $reference, string $snapshotReference): void
    {
        Assert::assertSame(
            $this->getSharedStorage()->get($snapshotReference),
            $this->getRangesAndDeliveryPrices($reference),
            sprintf('Ranges or delivery prices of carrier %s were modified', $reference)
        );
    }

    /**
     * @return array<string, array<int, array<string, string|int|null>>> rows indexed by table name
     */
    private function getRangesAndDeliveryPrices(string $reference): array
    {
        $carrierId = $this->referenceToId($reference);

        $rows = [];
        foreach (['range_price', 'range_weight', 'delivery'] as $table) {
            $rows[$table] = $this->selectRows(
                'SELECT * FROM ' . _DB_PREFIX_ . $table . ' WHERE id_carrier = ' . $carrierId . ' ORDER BY id_' . $table
            );
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, string|int|null>>
     */
    private function getDeliveryWithRange(int $deliveryId, string $rangeType): array
    {
        $rangeTable = 'range_' . bqSQL($rangeType);

        return $this->selectRows(
            'SELECT d.*, r.id_carrier AS range_id_carrier, r.delimiter1, r.delimiter2
            FROM ' . _DB_PREFIX_ . 'delivery d
            INNER JOIN ' . _DB_PREFIX_ . $rangeTable . ' r ON r.id_' . $rangeTable . ' = d.id_' . $rangeTable . '
            WHERE d.id_delivery = ' . $deliveryId
        );
    }

    /**
     * The query cache is skipped because the ranges are not written through the Db class.
     */
    private function selectRows(string $sql): array
    {
        $rows = Db::getInstance()->executeS($sql, true, false);
        Assert::assertIsArray($rows, 'Query failed: ' . Db::getInstance()->getMsgError());

        return $rows;
    }

    private function getZoneId(string $zoneReference): int
    {
        /** @var Zone $zone */
        $zone = $this->getSharedStorage()->get($zoneReference);

        return (int) $zone->id;
    }

    private function setCarrierRanges(string $reference, ?string $newReference, ShopConstraint $shopConstraint, TableNode $node): void
    {
        try {
            $initialCarrierId = $this->referenceToId($reference);
            $data = $node->getColumnsHash();

            foreach ($data as &$range) {
                try {
                    /** @var Zone $zone */
                    $zone = $this->getSharedStorage()->get($range['id_zone']);
                    $range['id_zone'] = $zone->id;
                } catch (RuntimeException $e) {
                    $this->setLastException(new CarrierConstraintException(
                        sprintf('Invalid zone id reference %d supplied. Zone id must be a positive integer.', $range['id_zone']),
                        CarrierConstraintException::INVALID_ZONE_ID
                    ));
                }
            }

            $command = new SetCarrierRangesCommand($initialCarrierId, $data, $shopConstraint);

            $carrierId = $this->getCommandBus()->handle($command);
            if ($newReference) {
                Assert::assertNotEquals($initialCarrierId, $carrierId->getValue(), 'Carrier ID was expected to be updated');
                $this->getSharedStorage()->set($newReference, $carrierId->getValue());
            } else {
                Assert::assertEquals($initialCarrierId, $carrierId->getValue(), 'Carrier ID was expected the remain the same');
            }

            // Reset cache so that the carrier becomes selectable
            Carrier::resetStaticCache();
        } catch (CarrierException $e) {
            $this->setLastException($e);
        }
    }

    private function getCarrierRanges(string $reference, ShopConstraint $shopConstraint, TableNode $node): void
    {
        try {
            $carrierId = $this->referenceToId($reference);

            $command = new GetCarrierRanges($carrierId, $shopConstraint);

            $rangesDatabase = $this->getCommandBus()->handle($command);
            $data = $node->getColumnsHash();
            $zoneIds = [];
            foreach ($data as &$range) {
                /** @var Zone $zone */
                $zone = $this->referencesToIds($range['id_zone'])[0];
                $range['id_zone'] = $zone->id;
                $zoneIds[] = $zone->id;
            }
            $rangesExpected = new CarrierRangesCollection($data);

            Assert::assertEquals($rangesExpected, $rangesDatabase);
        } catch (CarrierException $e) {
            $this->setLastException($e);
        }
    }

    private function getShopConstraint(string $shopReference): ShopConstraint
    {
        return ShopConstraint::shop((int) $this->referenceToId($shopReference));
    }
}

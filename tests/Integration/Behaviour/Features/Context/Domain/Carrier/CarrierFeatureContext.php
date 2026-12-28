<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain\Carrier;

use Behat\Gherkin\Node\TableNode;
use Carrier;
use Exception;
use Group;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\AddCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\EditCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetAvailableCarriers;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarrierForEditing;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Query\GetCarriersForProduct;
use PrestaShop\PrestaShop\Core\Domain\Carrier\QueryResult\EditableCarrier;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\CarrierId;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\OutOfRangeBehavior;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\ShippingMethod;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Grid\Data\Factory\GridDataFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\CarrierFilters;
use Tests\Integration\Behaviour\Features\Context\CommonFeatureContext;
use Tests\Integration\Behaviour\Features\Context\Domain\AbstractDomainFeatureContext;
use Tests\Integration\Behaviour\Features\Context\Domain\TaxRulesGroupFeatureContext;
use Tests\Resources\DummyFileUploader;
use Tests\Resources\Resetter\CarrierResetter;
use Tests\Resources\Resetter\ProductResetter;
use Zone;

class CarrierFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @AfterSuite
     */
    public static function restoreCarrierTablesAfterSuite(): void
    {
        CarrierResetter::resetCarrier();
        ProductResetter::resetProducts();
    }

    /**
     * @When I create carrier :reference with specified properties:
     */
    public function createCarrier(string $reference, TableNode $node): void
    {
        $properties = $this->localizeByRows($node);

        try {
            if (isset($properties['logoPathName']) && 'null' !== $properties['logoPathName']) {
                $tmpLogo = DummyFileUploader::upload($properties['logoPathName']);
                $properties['logoPathName'] = DummyFileUploader::upload($properties['logoPathName']);
            }

            if (isset($properties['associatedShops'])) {
                $associatedShops = $this->referencesToIds($properties['associatedShops']);
            } else {
                $associatedShops = [$this->getDefaultShopId()];
            }

            if (!empty($properties['delay'])) {
                $delay = $properties['delay'];
            } else {
                $delay = [$this->getDefaultLangId() => 'Shipping delay'];
            }

            if (isset($properties['zones'])) {
                $zones = $this->referencesToIds($properties['zones']);
                $keyToFilter = 'id';
            } else {
                $keyToFilter = 'id_zone';
                $zones = Zone::getZones(true);
            }

            $zoneIds = array_column($zones, $keyToFilter);

            if (!empty($properties['group_access'])) {
                $groupIds = $this->referencesToIds($properties['group_access']);
            } else {
                $groupIds = Group::getAllGroupIds();
            }

            $carrierId = $this->createCarrierUsingCommand(
                $properties['name'],
                $delay,
                (int) ($properties['grade'] ?? 0),
                $properties['trackingUrl'] ?? '',
                filter_var($properties['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                (int) ($properties['max_width'] ?? 0),
                (int) ($properties['max_height'] ?? 0),
                (int) ($properties['max_depth'] ?? 0),
                (int) ($properties['max_weight'] ?? 0),
                $groupIds,
                filter_var($properties['shippingHandling'] ?? true, FILTER_VALIDATE_BOOLEAN),
                filter_var($properties['isFree'] ?? false, FILTER_VALIDATE_BOOLEAN),
                $properties['shippingMethod'] ?? 'price',
                $properties['rangeBehavior'] ?? 'highest_range',
                $properties['logoPathName'] ?? null,
                $zoneIds,
                $associatedShops,
                isset($properties['position']) ? (int) $properties['position'] : null,
                $properties['deliveryType'] ?? null,
            );

            if (isset($tmpLogo)) {
                $this->fakeUploadLogo($tmpLogo, $carrierId->getValue());
            }

            $this->getSharedStorage()->set($reference, $carrierId->getValue());
        } catch (Exception $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I edit carrier :reference with specified properties:
     */
    public function editCarrierWithoutUpdate(string $reference, TableNode $node): void
    {
        try {
            $initialCarrierId = $this->getSharedStorage()->get($reference);
            $carrierId = $this->editCarrier($reference, null, $node);
            Assert::assertEquals($initialCarrierId, $carrierId->getValue(), 'Carrier ID was expected the remain the same');
        } catch (CarrierConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I edit carrier :reference with specified properties I get a new carrier referenced as :newReference:
     */
    public function editCarrierWithUpdate(string $reference, string $newReference, TableNode $node): void
    {
        try {
            $initialCarrierId = $this->getSharedStorage()->get($reference);
            $carrierId = $this->editCarrier($reference, $newReference, $node);
            Assert::assertNotEquals($initialCarrierId, $carrierId->getValue(), 'Carrier ID was expected to be updated');
        } catch (CarrierConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * The carrier ID may be changed after an update if it was already associated to an order, to help write
     * scenarios more easily this step automatically updates the ID referenced so that following steps can keep
     * using the same reference.
     *
     * @When I edit carrier :reference with specified properties and update its reference:
     */
    public function editCarrierWithPotentialUpdate(string $reference, TableNode $node): void
    {
        // We update carrier and references but without checking if it was modified
        try {
            $this->getSharedStorage()->get($reference);
            $this->editCarrier($reference, $reference, $node);
        } catch (CarrierConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I edit carrier :reference with specified properties I get a similar carrier called :newReference:
     */
    public function editCarrierWithUpdateButSimilar(string $reference, string $newReference, TableNode $node): void
    {
        try {
            $carrierId = $this->editCarrier($reference, $newReference, $node);
            Assert::assertEquals($this->getSharedStorage()->get($reference), $carrierId->getValue());
        } catch (CarrierConstraintException $e) {
            $this->setLastException($e);
        }
    }

    private function editCarrier(string $reference, ?string $newReference, TableNode $node): ?CarrierId
    {
        $properties = $this->localizeByRows($node);
        $carrierId = $this->referenceToId($reference);

        $command = new EditCarrierCommand($carrierId);
        // General information
        if (isset($properties['name'])) {
            $command->setName($properties['name']);
        }
        if (isset($properties['delay'])) {
            $command->setLocalizedDelay($properties['delay']);
        }
        if (isset($properties['grade'])) {
            $command->setGrade((int) $properties['grade']);
        }
        if (isset($properties['trackingUrl'])) {
            $command->setTrackingUrl($properties['trackingUrl']);
        }
        if (isset($properties['position'])) {
            $command->setPosition((int) $properties['position']);
        }
        if (isset($properties['active'])) {
            $command->setActive(filter_var($properties['active'], FILTER_VALIDATE_BOOLEAN));
        }
        if (isset($properties['max_width'])) {
            $command->setMaxWidth((int) $properties['max_width']);
        }
        if (isset($properties['max_height'])) {
            $command->setMaxHeight((int) $properties['max_height']);
        }
        if (isset($properties['max_depth'])) {
            $command->setMaxDepth((int) $properties['max_depth']);
        }
        if (isset($properties['max_weight'])) {
            $command->setMaxWeight((int) $properties['max_weight']);
        }
        if (isset($properties['group_access'])) {
            $command->setAssociatedGroupIds($this->referencesToIds($properties['group_access']));
        }

        if (isset($properties['zones'])) {
            $zones = $this->referencesToIds($properties['zones']);
            $command->setZones(array_column($zones, 'id'));
        }

        if (isset($properties['associatedShops'])) {
            $command->setAssociatedShopIds($this->referencesToIds($properties['associatedShops']));
        }

        if (isset($properties['logoPathName']) && 'null' !== $properties['logoPathName']) {
            if ('' !== $properties['logoPathName']) {
                $tmpLogo = DummyFileUploader::upload($properties['logoPathName']);
            }
            $command->setLogoPathName($tmpLogo ?? '');
        }

        // Shipping information
        if (isset($properties['shippingHandling'])) {
            $command->setAdditionalHandlingFee(filter_var($properties['shippingHandling'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($properties['isFree'])) {
            $command->setIsFree(filter_var($properties['isFree'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($properties['shippingMethod'])) {
            $command->setShippingMethod($this->convertShippingMethodToInt($properties['shippingMethod']));
        }

        if (isset($properties['rangeBehavior'])) {
            $command->setRangeBehavior($this->convertOutOfRangeBehaviorToInt($properties['rangeBehavior']));
        }

        if (isset($properties['deliveryType'])) {
            $command->setDeliveryType($properties['deliveryType']);
        }

        $newCarrierId = $this->getCommandBus()->handle($command);

        if (isset($tmpLogo)) {
            $this->fakeUploadLogo($tmpLogo, $newCarrierId->getValue());
        }
        if ($newReference) {
            $this->getSharedStorage()->set($newReference, $newCarrierId->getValue());
        }

        // Reset cache so that the carrier becomes selectable
        Carrier::resetStaticCache();

        return $newCarrierId;
    }

    /**
     * @Then carrier :reference should have the following properties:
     *
     * @param string $reference
     * @param TableNode $tableNode
     */
    public function assertCarrierProperties(string $reference, TableNode $tableNode): void
    {
        $carrier = $this->getCarrier($reference);
        $data = $this->localizeByRows($tableNode);

        // General information
        if (isset($data['name'])) {
            Assert::assertEquals($data['name'], $carrier->getName());
        }
        if (isset($data['grade'])) {
            Assert::assertEquals($data['grade'], $carrier->getGrade());
        }
        if (isset($data['trackingUrl'])) {
            Assert::assertEquals($data['trackingUrl'], $carrier->getTrackingUrl());
        }
        if (isset($data['position'])) {
            Assert::assertEquals($data['position'], $carrier->getPosition());
        }
        if (isset($data['active'])) {
            Assert::assertEquals(
                filter_var($data['active'], FILTER_VALIDATE_BOOLEAN),
                $carrier->isActive()
            );
        }
        if (isset($data['delay'])) {
            Assert::assertEquals($data['delay'], $carrier->getLocalizedDelay());
        }
        if (isset($data['max_width'])) {
            Assert::assertEquals($data['max_width'], $carrier->getMaxWidth());
        }
        if (isset($data['max_height'])) {
            Assert::assertEquals($data['max_height'], $carrier->getMaxHeight());
        }
        if (isset($data['max_depth'])) {
            Assert::assertEquals($data['max_depth'], $carrier->getMaxDepth());
        }
        if (isset($data['max_weight'])) {
            Assert::assertEquals($data['max_weight'], $carrier->getMaxWeight());
        }
        if (isset($data['group_access'])) {
            Assert::assertEquals($this->referencesToIds($data['group_access']), $carrier->getAssociatedGroupIds());
        }

        // Shipping information
        if (isset($data['shippingHandling'])) {
            Assert::assertEquals(
                filter_var($data['shippingHandling'], FILTER_VALIDATE_BOOLEAN),
                $carrier->hasAdditionalHandlingFee()
            );
        }

        if (isset($data['isFree'])) {
            Assert::assertEquals(
                filter_var($data['isFree'], FILTER_VALIDATE_BOOLEAN),
                $carrier->isFree()
            );
        }

        if (isset($data['shippingMethod'])) {
            Assert::assertEquals(
                $this->convertShippingMethodToInt($data['shippingMethod']),
                $carrier->getShippingMethod()
            );
        }

        if (isset($data['taxRuleGroup'])) {
            if (empty($data['taxRuleGroup'])) {
                $expectedId = 0;
            } else {
                $expectedId = TaxRulesGroupFeatureContext::getTaxRulesGroupByName($data['taxRuleGroup'])->id;
            }
            Assert::assertEquals($expectedId, $carrier->getIdTaxRuleGroup());
        }

        if (isset($data['rangeBehavior'])) {
            Assert::assertEquals(
                $this->convertOutOfRangeBehaviorToInt($data['rangeBehavior']),
                $carrier->getRangeBehavior()
            );
        }

        if (isset($data['deliveryType'])) {
            Assert::assertSame($data['deliveryType'], $carrier->getDeliveryType());
        }

        if (isset($data['associatedShops'])) {
            Assert::assertEquals(
                $this->referencesToIds($data['associatedShops']),
                $carrier->getAssociatedShopIds(),
            );
        }

        if (isset($data['ordersCount'])) {
            Assert::assertEquals($data['ordersCount'], $carrier->getOrdersCount());
        }
    }

    /**
     * @Then carrier :reference should have a logo
     */
    public function carrierShouldHaveALogo(string $reference)
    {
        $carrier = $this->getCarrier($reference);
        Assert::assertEquals($carrier->getLogoPath(), _THEME_SHIP_DIR_ . $carrier->getCarrierId() . '.jpg');
    }

    /**
     * @Then carrier :reference shouldn't have a logo
     */
    public function carrierShouldntHaveALogo(string $reference)
    {
        $carrier = $this->getCarrier($reference);
        Assert::assertNull($carrier->getLogoPath());
    }

    /**
     * @Then carrier should throw an error with error code :errorCode
     */
    public function saveCarrierShouldThrowAnError(string $errorCode)
    {
        $this->assertLastErrorIs(
            CarrierConstraintException::class,
            constant(CarrierConstraintException::class . '::' . $errorCode)
        );
    }

    /**
     * @When I soft delete carrier :reference
     */
    public function deleteCarrier(string $reference): void
    {
        try {
            // here we use objectmodel for soft delete because CQRS command delete a carrier soft delete only if is linked to an order
            $carrierId = $this->referenceToId($reference);
            $carrier = new Carrier($carrierId);
            $carrier->deleted = true;
            $carrier->save();
        } catch (Exception $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the products :products should have the following carriers with address :address:
     */
    public function assertCarriersWithState(string $products, string $address, TableNode $table)
    {
        $expectedRows = $table->getColumnsHash();

        $expectedAvailable = [];
        $expectedFiltered = [];
        $currentCarrierId = null;

        foreach ($expectedRows as $row) {
            $carrier = ['name' => $row['carrier']];

            if (!empty($row['carrier_reference'])) {
                $currentCarrier = new Carrier($this->getCarrier($row['carrier_reference'])->getCarrierId());
                if ($currentCarrier->deleted) {
                    $currentCarrierId = $currentCarrier->id;
                }
            }

            if (strtolower($row['state']) === 'available') {
                $expectedAvailable[] = $carrier;
            } elseif (strtolower($row['state']) === 'filtered') {
                $expectedFiltered[] = [
                    'carrier' => $row['carrier'],
                    'products' => $row['products'] ?? '',
                ];
            }
        }
        $productNames = explode(',', $products);
        $productQuantities = [];

        foreach ($productNames as $productName) {
            $productQuantities[] = [
                'productId' => $this->referenceToId(trim($productName)),
                'quantity' => 1,
            ];
        }

        $carriersResult = $this->getQueryBus()->handle(
            new GetAvailableCarriers($productQuantities, $this->referenceToId($address), $currentCarrierId)
        );

        $actualAvailable = array_map(function ($carrierSummary) {
            return ['name' => $carrierSummary->getName()];
        }, $carriersResult->getAvailableCarriers());

        $actualFiltered = [];

        foreach ($carriersResult->getFilteredOutCarriers() as $removedCarrier) {
            $carrierName = $removedCarrier->getCarrier()->getName();
            $productNames = array_map(function ($productSummary) {
                return $productSummary->getName();
            }, $removedCarrier->getProducts());

            $actualFiltered[] = [
                'carrier' => $carrierName,
                'products' => implode(', ', $productNames),
            ];
        }

        Assert::assertEqualsCanonicalizing($expectedAvailable, $actualAvailable, 'Available carriers do not match expected.');
        Assert::assertEqualsCanonicalizing($expectedFiltered, $actualFiltered, 'Filtered carriers do not match expected.');
    }

    /**
     * @When I search available carriers for address :address with the following raw product quantities:
     */
    public function searchAvailableCarriersWithRawProductQuantities(string $address, TableNode $table): void
    {
        $productQuantities = [];
        foreach ($table->getColumnsHash() as $row) {
            $productQuantity = [];
            if (isset($row['product']) && $row['product'] !== '') {
                $productQuantity['productId'] = $this->referenceToId($row['product']);
            }
            if (isset($row['quantity']) && $row['quantity'] !== '') {
                $productQuantity['quantity'] = (int) $row['quantity'];
            }
            $productQuantities[] = $productQuantity;
        }

        try {
            $this->getQueryBus()->handle(
                new GetAvailableCarriers($productQuantities, $this->referenceToId($address))
            );
        } catch (CarrierConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the product :productReference should have the following carriers assigned:
     */
    public function assertCarriersForProduct(string $productReference, TableNode $table): void
    {
        $productId = $this->referenceToId($productReference);
        $carriers = $this->getQueryBus()->handle(new GetCarriersForProduct($productId));

        $expectedCarrierNames = array_column($table->getColumnsHash(), 'name');
        $actualCarrierNames = array_map(fn ($c) => $c->getName(), $carriers);

        Assert::assertEqualsCanonicalizing($expectedCarrierNames, $actualCarrierNames);
    }

    private function createCarrierUsingCommand(
        string $name,
        array $delay,
        int $grade,
        string $trackingUrl,
        bool $active,
        int $max_width,
        int $max_height,
        int $max_depth,
        int $max_weight,
        array $group_access,
        bool $hasAdditionalHandlingFee,
        bool $isFree,
        string $shippingMethod,
        string $rangeBehavior,
        ?string $logoPathName,
        array $zones,
        array $associatedShops,
        ?int $position,
        ?string $deliveryType,
    ): CarrierId {
        // The delivery type is only passed when the scenario gives one, so that the default of the command is tested
        $optionalArguments = null !== $deliveryType ? [$deliveryType] : [];
        $command = new AddCarrierCommand(
            $name,
            $delay,
            $grade,
            $trackingUrl,
            $active,
            $group_access,
            $hasAdditionalHandlingFee,
            $isFree,
            $this->convertShippingMethodToInt($shippingMethod),
            $this->convertOutOfRangeBehaviorToInt($rangeBehavior),
            $zones,
            $associatedShops,
            $max_width,
            $max_height,
            $max_depth,
            $max_weight,
            $logoPathName,
            ...$optionalArguments,
        );

        if (null !== $position) {
            $command->setPosition($position);
        }

        return $this->getCommandBus()->handle($command);
    }

    private function getCarrier(string $reference): EditableCarrier
    {
        $id = $this->referenceToId($reference);

        return $this->getCommandBus()->handle(new GetCarrierForEditing($id, ShopConstraint::allShops()));
    }

    private function fakeUploadLogo(string $filename, int $carrierId): void
    {
        if ('' !== $filename) {
            copy($filename, _PS_SHIP_IMG_DIR_ . $carrierId . '.jpg');
        }
    }

    /**
     * @Then the carriers list should be ordered as following:
     */
    public function assertCarriersListOrder(TableNode $tableNode): void
    {
        $listedPositions = $this->getPositionsFromCarriersList();
        $previousPosition = null;
        foreach ($tableNode->getColumnsHash() as $expectedCarrier) {
            $reference = $expectedCarrier['reference'];
            $carrierId = $this->getSharedStorage()->get($reference);
            Assert::assertArrayHasKey($carrierId, $listedPositions, sprintf('Carrier %s is not in the carriers list', $reference));

            if (null !== $previousPosition) {
                Assert::assertGreaterThan(
                    $previousPosition,
                    $listedPositions[$carrierId],
                    sprintf('Carrier %s is not listed after the previous one', $reference)
                );
            }
            $previousPosition = $listedPositions[$carrierId];
        }
    }

    /**
     * @Then carrier :reference should be at position :position in the carriers list
     */
    public function assertCarrierPositionInList(string $reference, int $position): void
    {
        $listedPositions = $this->getPositionsFromCarriersList();
        $carrierId = $this->getSharedStorage()->get($reference);
        Assert::assertArrayHasKey($carrierId, $listedPositions, sprintf('Carrier %s is not in the carriers list', $reference));
        Assert::assertSame($position, $listedPositions[$carrierId], sprintf('Unexpected position for carrier %s', $reference));
    }

    /**
     * This is the invariant broken by assigning a position without reordering the other carriers.
     *
     * @Then no carriers should share the same position
     */
    public function assertCarrierPositionsAreUnique(): void
    {
        $listedPositions = $this->getPositionsFromCarriersList();
        Assert::assertSame(
            array_unique($listedPositions),
            $listedPositions,
            'Some carriers of the list share the same position'
        );
    }

    /**
     * No CQRS query returns the positions, so they are read from the data of the carriers list, which is also what the
     * drag and drop reordering relies on. The grid factory itself is not used because it builds the filter form, which
     * needs the admin theme templates and is not available from the CLI.
     *
     * @return array<int, int> the listed positions, indexed by carrier id
     */
    private function getPositionsFromCarriersList(): array
    {
        /** @var GridDataFactoryInterface $carrierGridDataFactory */
        $carrierGridDataFactory = CommonFeatureContext::getContainer()->get('prestashop.core.grid.data.factory.carrier_decorator');
        $carrierGridData = $carrierGridDataFactory->getData(new CarrierFilters(CarrierFilters::getDefaults()));

        $listedPositions = [];
        foreach ($carrierGridData->getRecords()->all() as $carrierRecord) {
            $listedPositions[(int) $carrierRecord['id_carrier']] = (int) $carrierRecord['position'];
        }

        return $listedPositions;
    }

    /**
     * @param string $shippingMethod
     *
     * @return int
     */
    protected function convertShippingMethodToInt(string $shippingMethod): int
    {
        $intValues = [
            'weight' => ShippingMethod::BY_WEIGHT,
            'price' => ShippingMethod::BY_PRICE,
            'invalid' => 42, // This random number is hardcoded intentionally to reflect invalid shipping method
        ];

        return $intValues[$shippingMethod];
    }

    /**
     * @param string $outOfRangeBehavior
     *
     * @return int
     */
    protected function convertOutOfRangeBehaviorToInt(string $outOfRangeBehavior): int
    {
        $intValues = [
            'highest_range' => OutOfRangeBehavior::USE_HIGHEST_RANGE,
            'disabled' => OutOfRangeBehavior::DISABLED,
            'invalid' => 42, // This random number is hardcoded intentionally to reflect invalid out of range behavior
        ];

        return $intValues[$outOfRangeBehavior];
    }
}

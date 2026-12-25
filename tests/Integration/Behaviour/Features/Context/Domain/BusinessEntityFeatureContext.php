<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Address;
use Behat\Gherkin\Node\TableNode;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Context\ShopContextBuilder;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\BulkDeleteBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\DeleteBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\EditBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BulkDeleteBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetBusinessEntityForEditing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetBusinessEntityForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetDuplicateBusinessIdentifiers;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetPendingBusinessEntitiesCount;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\AddressForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\BusinessEntityForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\EditableBusinessEntity;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\AbstractBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Entity\B2B\B2bRole;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityAddress;
use PrestaShopBundle\Entity\B2B\BusinessEntityCustomerB2b;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\B2B\CustomerB2b;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Entity\Enum\CustomerB2bStatus;
use Tests\Integration\Behaviour\Features\Context\CommonFeatureContext;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;
use Validate;

/**
 * @phpstan-import-type NewAddressData from AbstractBusinessEntityAddress
 */
class BusinessEntityFeatureContext extends AbstractDomainFeatureContext
{
    private const DEFAULT_SHOP_ID = 1;
    private const DEFAULT_CUSTOMER_GROUP_ID = 3;
    private const DEFAULT_COUNTRY_ID = 8;
    private const DEFAULT_BUSINESS_IDENTIFIER_LABEL = 'VAT number';
    private const DEFAULT_BUSINESS_IDENTIFIER_VALUE = 'FR00000000000';

    /**
     * Offset kept above the fixture customers so each linked CustomerB2b gets a distinct
     * id_customer (unique index) without colliding with them.
     */
    private const FIRST_LINKED_CUSTOMER_ID = 1000;

    private array $businessEntityDetails = [];
    private array $billingAddresses = [];
    private array $shippingAddresses = [];
    private ?array $identifiers = null;
    private ?BusinessEntityId $lastBusinessEntityId;
    private int $linkedCustomerSequence = 0;

    /**
     * @BeforeScenario
     */
    public function setUpDefaultShopContext(): void
    {
        /** @var ShopContextBuilder $shopContextBuilder */
        $shopContextBuilder = CommonFeatureContext::getContainer()->get('test_shop_context_builder');
        $shopContextBuilder->setShopConstraint(ShopConstraint::shop(self::DEFAULT_SHOP_ID));
        $shopContextBuilder->setShopId(self::DEFAULT_SHOP_ID);
    }

    /**
     * @Given there is a business entity with the following details:
     */
    public function thereIsABusinessEntityWithFollowingDetails(TableNode $table): void
    {
        $this->businessEntityDetails = $table->getRowsHash();
        $this->billingAddresses = [];
        $this->shippingAddresses = [];
        $this->identifiers = null;
    }

    /**
     * @Given the business entity has the following billing addresses:
     */
    public function businessEntityHasFollowingBillingAddresses(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->billingAddresses[] = $this->buildAddress($row);
        }
    }

    /**
     * @Given the business entity has the following shipping addresses:
     */
    public function businessEntityHasFollowingShippingAddresses(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->shippingAddresses[] = $this->buildAddress($row);
        }
    }

    /**
     * @When I add the business entity
     */
    public function iAddTheBusinessEntity(): void
    {
        try {
            $command = new AddBusinessEntityCommand(
                $this->businessEntityDetails['name'],
                $this->businessEntityDetails['legal_name'],
                $this->businessEntityDetails['external_ref'] ?? null,
                (bool) ($this->businessEntityDetails['delivery_authorized'] ?? true),
                BusinessEntityStatus::from($this->businessEntityDetails['status']),
                isset($this->businessEntityDetails['shop'])
                    ? (int) $this->getSharedStorage()->get($this->businessEntityDetails['shop'])
                    : (int) ($this->businessEntityDetails['shop_id'] ?? self::DEFAULT_SHOP_ID),
                (int) ($this->businessEntityDetails['customer_group_id'] ?? self::DEFAULT_CUSTOMER_GROUP_ID),
                (bool) ($this->businessEntityDetails['billing_as_shipping'] ?? false),
                $this->billingAddresses,
                $this->shippingAddresses,
                $this->identifiers ?? [$this->buildIdentifier(self::DEFAULT_BUSINESS_IDENTIFIER_LABEL, self::DEFAULT_BUSINESS_IDENTIFIER_VALUE)]
            );

            $this->lastBusinessEntityId = $this->getCommandBus()->handle($command);
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity should be successfully created
     */
    public function businessEntityShouldBeSuccessfullyCreated(): void
    {
        Assert::assertNotNull($this->lastBusinessEntityId, 'Business entity was not created');
    }

    /**
     * @Then the business entity :name should exist in the database
     */
    public function businessEntityShouldExistInDatabase(string $name): void
    {
        // TODO: use CQRS when it will be available
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $repository = $entityManager->getRepository(BusinessEntity::class);

        /** @var BusinessEntity|null $businessEntity */
        $businessEntity = $repository->findOneBy(['name' => $name]);

        Assert::assertNotNull($businessEntity, sprintf('Business entity with name "%s" not found in database', $name));
        Assert::assertEquals($name, $businessEntity->getName());

        if (isset($this->businessEntityDetails['legal_name'])) {
            Assert::assertEquals($this->businessEntityDetails['legal_name'], $businessEntity->getLegalName());
        }
    }

    /**
     * @Then the business entity :name should not exist in the database
     */
    public function businessEntityShouldNotExistInDatabase(string $name): void
    {
        $businessEntity = $this->getContainer()
            ->get('doctrine.orm.entity_manager')
            ->getRepository(BusinessEntity::class)
            ->findOneBy(['name' => $name]);

        Assert::assertNull($businessEntity, sprintf('Business entity with name "%s" should not have been created', $name));
    }

    /**
     * @Then the business entity :name should belong to customer group :groupId
     */
    public function businessEntityShouldBelongToCustomerGroup(string $name, int $groupId): void
    {
        $businessEntity = $this->getBusinessEntityByName($name);
        Assert::assertSame(
            $groupId,
            $businessEntity->getIdCustomerGroup(),
            sprintf('Business entity "%s" customer group mismatch', $name)
        );
    }

    /**
     * @Then the business entity :name should be attached to shop :shopId
     */
    public function businessEntityShouldBeAttachedToShop(string $name, int $shopId): void
    {
        $businessEntity = $this->getBusinessEntityByName($name);
        Assert::assertSame(
            $shopId,
            $businessEntity->getIdShop(),
            sprintf('Business entity "%s" shop mismatch', $name)
        );
    }

    /**
     * @Then the business entity :name should have :count address(es)
     */
    public function businessEntityShouldHaveCountAddresses(string $name, int $count): void
    {
        $businessEntity = $this->getBusinessEntityByName($name);
        Assert::assertCount($count, $businessEntity->getBusinessEntityAddresses());
    }

    /**
     * @Then the address with alias :alias for business entity :name should have type :type
     */
    public function addressWithAliasShouldHaveType(string $alias, string $name, string $type): void
    {
        $businessEntityAddress = $this->getBusinessEntityAddressByAlias($name, $alias);
        Assert::assertEquals(AddressTypeEnum::from($type), $businessEntityAddress->getAddressType());
    }

    /**
     * @Then the address with alias :alias for business entity :name should have type :type and be default
     */
    public function addressWithAliasShouldHaveTypeAndBeDefault(string $alias, string $name, string $type): void
    {
        $businessEntityAddress = $this->getBusinessEntityAddressByAlias($name, $alias);
        Assert::assertEquals(AddressTypeEnum::from($type), $businessEntityAddress->getAddressType());
        Assert::assertTrue($businessEntityAddress->isDefault());
    }

    /**
     * @Then the address with alias :alias for business entity :name should have phone :phone and mobile phone :mobile
     */
    public function addressWithAliasShouldHavePhones(string $alias, string $name, string $phone, string $mobile): void
    {
        $businessEntityAddress = $this->getBusinessEntityAddressByAlias($name, $alias);
        $address = new Address($businessEntityAddress->getAddressId());
        Assert::assertEquals($phone, $address->phone);
        Assert::assertEquals($mobile, $address->phone_mobile);
    }

    /**
     * @Then the address with alias :alias for business entity :name should have identification number :dni
     */
    public function addressWithAliasShouldHaveIdentificationNumber(string $alias, string $name, string $dni): void
    {
        $businessEntityAddress = $this->getBusinessEntityAddressByAlias($name, $alias);
        Assert::assertSame($dni, (new Address($businessEntityAddress->getAddressId()))->dni);
    }

    /**
     * @When the address with alias :alias for business entity :name is soft deleted
     */
    public function softDeleteAddressWithAlias(string $alias, string $name): void
    {
        $businessEntityAddress = $this->getBusinessEntityAddressByAlias($name, $alias);

        $address = new Address($businessEntityAddress->getAddressId());
        $address->deleted = true;
        $address->save();
    }

    /**
     * @When I view the business entity with id :businessEntityId
     */
    public function iViewTheBusinessEntityWithId(int $businessEntityId): void
    {
        try {
            $this->getQueryBus()->handle(new GetBusinessEntityForViewing($businessEntityId));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity :name should have the following view properties:
     */
    public function businessEntityShouldHaveViewProperties(string $name, TableNode $tableNode): void
    {
        $viewed = $this->getBusinessEntityForViewingByName($name);
        $data = $tableNode->getRowsHash();

        if (isset($data['name'])) {
            Assert::assertSame($data['name'], $viewed->getName());
        }
        if (isset($data['legal_name'])) {
            Assert::assertSame($data['legal_name'], $viewed->getLegalName());
        }
        if (isset($data['status'])) {
            Assert::assertSame(BusinessEntityStatus::from($data['status']), $viewed->getStatus());
        }
        if (isset($data['linked_customers_count'])) {
            Assert::assertSame((int) $data['linked_customers_count'], $viewed->getLinkedCustomersCount());
        }
        if (isset($data['addresses_count'])) {
            Assert::assertSame((int) $data['addresses_count'], $viewed->getAddressesCount());
        }
        if (isset($data['customer_group_name'])) {
            Assert::assertSame($data['customer_group_name'], $viewed->getCustomerGroupName());
        }
        if (isset($data['missing_invoice_address'])) {
            Assert::assertSame((bool) $data['missing_invoice_address'], $viewed->isMissingInvoiceAddress());
        }
        if (isset($data['missing_default_delivery_address'])) {
            Assert::assertSame((bool) $data['missing_default_delivery_address'], $viewed->isMissingDefaultDeliveryAddress());
        }
    }

    /**
     * @Then the business entity :name should have created and updated timestamps
     */
    public function businessEntityShouldHaveTimestamps(string $name): void
    {
        $viewed = $this->getBusinessEntityForViewingByName($name);

        // The entity was just created by the scenario, so both timestamps must carry a real recent
        // date and not merely look like one.
        Assert::assertGreaterThan(new DateTimeImmutable('-1 hour'), $viewed->getCreatedAt());
        Assert::assertLessThanOrEqual(new DateTimeImmutable('+1 minute'), $viewed->getCreatedAt());
        Assert::assertGreaterThanOrEqual($viewed->getCreatedAt(), $viewed->getUpdatedAt());
    }

    /**
     * @Then the business entity :name should have :count billing address(es)
     */
    public function businessEntityShouldHaveBillingAddresses(string $name, int $count): void
    {
        $viewed = $this->getBusinessEntityForViewingByName($name);
        Assert::assertCount($count, $viewed->getInvoiceAddresses());
    }

    /**
     * @Then the business entity :name should have :count shipping address(es)
     */
    public function businessEntityShouldHaveShippingAddresses(string $name, int $count): void
    {
        $viewed = $this->getBusinessEntityForViewingByName($name);
        Assert::assertCount($count, $viewed->getDeliveryAddresses());
    }

    /**
     * @Then the business entity :name :type address :alias formatted address should contain :value
     */
    public function businessEntityAddressFormattedAddressShouldContain(string $name, string $type, string $alias, string $value): void
    {
        Assert::assertStringContainsString($value, $this->getFormattedAddress($name, $type, $alias));
    }

    /**
     * The formatted address must never expose the placeholder the creation handler stores in the
     * legacy firstname/lastname columns: it is what the formatter's "avoid" rules exist for.
     *
     * @Then the business entity :name :type address :alias formatted address should not contain :value
     */
    public function businessEntityAddressFormattedAddressShouldNotContain(string $name, string $type, string $alias, string $value): void
    {
        Assert::assertStringNotContainsString($value, $this->getFormattedAddress($name, $type, $alias));
    }

    /**
     * @Then the first :type address of business entity :name should be :alias
     */
    public function firstAddressOfTypeShouldBe(string $type, string $name, string $alias): void
    {
        $addresses = $this->getViewedAddressesByType($name, $type);

        Assert::assertNotEmpty($addresses, sprintf('Business entity "%s" has no %s address', $name, $type));
        Assert::assertSame(
            $alias,
            $addresses[0]->getAlias(),
            sprintf('The default %s address of business entity "%s" is not listed first', $type, $name)
        );
    }

    private function getFormattedAddress(string $name, string $type, string $alias): string
    {
        foreach ($this->getViewedAddressesByType($name, $type) as $address) {
            if ($address->getAlias() === $alias) {
                return $address->getFormattedAddress();
            }
        }

        Assert::fail(sprintf('No %s address with alias "%s" for business entity "%s"', $type, $alias, $name));
    }

    /**
     * @return AddressForViewing[]
     */
    private function getViewedAddressesByType(string $name, string $type): array
    {
        $viewed = $this->getBusinessEntityForViewingByName($name);

        return AddressTypeEnum::DELIVERY->value === $type
            ? $viewed->getDeliveryAddresses()
            : $viewed->getInvoiceAddresses();
    }

    /**
     * @Then I should get an error that the business entity was not found
     */
    public function assertLastErrorIsBusinessEntityNotFound(): void
    {
        $this->assertLastErrorIs(BusinessEntityNotFoundException::class);
    }

    /**
     * @Given there is a business entity named :name with status :status
     */
    public function thereIsABusinessEntityNamedWithStatus(string $name, string $status): void
    {
        $command = new AddBusinessEntityCommand(
            $name,
            $name . ' Legal',
            null,
            true,
            BusinessEntityStatus::from($status),
            self::DEFAULT_SHOP_ID,
            self::DEFAULT_CUSTOMER_GROUP_ID,
            true,
            [['alias' => 'Billing', 'address1' => '1 Main St', 'city' => 'Paris', 'postcode' => '75001', 'countryId' => self::DEFAULT_COUNTRY_ID, 'default' => true]],
            [],
            [$this->buildIdentifier(self::DEFAULT_BUSINESS_IDENTIFIER_LABEL, self::DEFAULT_BUSINESS_IDENTIFIER_VALUE)]
        );

        $this->getCommandBus()->handle($command);
    }

    /**
     * @Given the business entity :name is linked to :count b2b customers
     */
    public function businessEntityIsLinkedToB2bCustomers(string $name, int $count): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $businessEntity = $this->getBusinessEntityByName($name);

        $role = new B2bRole();
        $role->setRole(sprintf('behat-member-%d-%d', $businessEntity->getId(), ++$this->linkedCustomerSequence));
        $entityManager->persist($role);

        for ($i = 1; $i <= $count; ++$i) {
            $customerB2b = new CustomerB2b();
            // ps_customer_b2b carries a unique index on id_customer and the tables are only restored
            // @BeforeFeature, so the ids have to stay distinct across every call of this step —
            // including two calls on the same business entity.
            $customerB2b->setIdCustomer(self::FIRST_LINKED_CUSTOMER_ID + ++$this->linkedCustomerSequence);
            $customerB2b->setStatus(CustomerB2bStatus::ACTIVE);
            $customerB2b->setCreatedAt(new DateTime());
            $customerB2b->setUpdatedAt(new DateTime());
            $entityManager->persist($customerB2b);

            $link = new BusinessEntityCustomerB2b();
            $link->setBusinessEntity($businessEntity);
            $link->setCustomerB2b($customerB2b);
            $link->setB2bRole($role);
            $link->setCreatedAt(new DateTime());
            $link->setUpdatedAt(new DateTime());
            $entityManager->persist($link);
        }

        $entityManager->flush();
    }

    /**
     * @Then the pending business entities count should be :count
     */
    public function thePendingBusinessEntitiesCountShouldBe(int $count): void
    {
        $actual = $this->getQueryBus()->handle(new GetPendingBusinessEntitiesCount());
        Assert::assertSame($count, $actual);
    }

    private function getBusinessEntityForViewingByName(string $name): BusinessEntityForViewing
    {
        $businessEntityId = $this->getBusinessEntityByName($name)->getId();

        return $this->getQueryBus()->handle(new GetBusinessEntityForViewing($businessEntityId));
    }

    /**
     * @Given the business entity has the following business identifiers:
     */
    public function theBusinessEntityHasTheFollowingBusinessIdentifiers(TableNode $table): void
    {
        $this->identifiers = $this->buildIdentifiers($table);
    }

    /**
     * @Given the business entity has no business identifier
     */
    public function theBusinessEntityHasNoBusinessIdentifier(): void
    {
        $this->identifiers = [];
    }

    /**
     * @When I edit the business identifiers of the business entity :name with:
     */
    public function iEditTheBusinessIdentifiers(string $name, TableNode $table): void
    {
        $businessEntity = $this->getBusinessEntityByName($name);

        try {
            $this->getCommandBus()->handle(new SetBusinessEntityIdentifiersCommand(
                $businessEntity->getId(),
                $this->buildIdentifiers($table),
                ShopConstraint::shop(self::DEFAULT_SHOP_ID)
            ));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity :name should carry the following business identifiers:
     */
    public function businessEntityShouldCarryTheFollowingBusinessIdentifiers(string $name, TableNode $table): void
    {
        $this->getContainer()->get('doctrine.orm.entity_manager')->clear();

        $expected = [];
        foreach ($table->getColumnsHash() as $row) {
            $expected[$row['label']] = $row['value'];
        }

        $actual = [];
        foreach ($this->getBusinessEntityByName($name)->getBusinessEntityIdentifiers() as $businessEntityIdentifier) {
            $actual[$businessEntityIdentifier->getBusinessIdentifier()->getLabel()] = $businessEntityIdentifier->getValue();
        }

        ksort($expected);
        ksort($actual);

        Assert::assertSame($expected, $actual);
    }

    /**
     * @When I edit the addresses of the business entity :name using the billing address as shipping address:
     */
    public function iEditTheAddressesUsingTheBillingAddressAsShippingAddress(string $name, TableNode $table): void
    {
        $this->editAddresses($name, true, $table);
    }

    /**
     * @When I edit the addresses of the business entity :name with separate shipping addresses:
     */
    public function iEditTheAddressesWithSeparateShippingAddresses(string $name, TableNode $table): void
    {
        $this->editAddresses($name, false, $table);
    }

    /**
     * @When I edit the addresses of the business entity with id :businessEntityId
     */
    public function iEditTheAddressesOfTheBusinessEntityWithId(int $businessEntityId): void
    {
        try {
            $this->getCommandBus()->handle(
                new SetBusinessEntityAddressesCommand(
                    $businessEntityId,
                    true,
                    [$this->buildAddress([
                        'alias' => 'Missing',
                        'address1' => '1 Missing St',
                        'city' => 'Paris',
                        'postcode' => '75001',
                        'country_id' => (string) self::DEFAULT_COUNTRY_ID,
                        'is_default' => '1',
                    ])],
                    [],
                    ShopConstraint::shop(self::DEFAULT_SHOP_ID)
                )
            );
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity :name should have the following addresses:
     */
    public function businessEntityShouldHaveTheFollowingAddresses(string $name, TableNode $table): void
    {
        $actual = [];
        foreach ($this->getBusinessEntityByName($name)->getBusinessEntityAddresses() as $businessEntityAddress) {
            $address = new Address($businessEntityAddress->getAddressId());
            $actual[] = [$address->alias, $businessEntityAddress->getAddressType()->value, $businessEntityAddress->isDefault()];
        }

        $this->assertSameAddresses($table, $actual);
    }

    /**
     * @Then the address with alias :alias should still exist
     */
    public function addressWithAliasShouldStillExist(string $alias): void
    {
        Assert::assertSame(
            ['0'],
            $this->getDeletedFlagsOfAddressesWithAlias($alias),
            sprintf('Expected exactly one address with alias "%s", not deleted', $alias)
        );
    }

    /**
     * @Then no address with alias :alias should exist
     */
    public function noAddressWithAliasShouldExist(string $alias): void
    {
        Assert::assertSame([], $this->getDeletedFlagsOfAddressesWithAlias($alias), sprintf('Expected no address with alias "%s"', $alias));
    }

    /**
     * @return list<string>
     */
    private function getDeletedFlagsOfAddressesWithAlias(string $alias): array
    {
        $deletedFlags = $this->getContainer()->get('doctrine.orm.entity_manager')->getConnection()->createQueryBuilder()
            ->select('a.deleted')
            ->from(_DB_PREFIX_ . 'address', 'a')
            ->where('a.alias = :alias')
            ->setParameter('alias', $alias)
            ->orderBy('a.id_address', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map('strval', $deletedFlags);
    }

    /**
     * @Then I should get an error that the address is not linked to the business entity
     */
    public function assertLastErrorIsAddressNotLinked(): void
    {
        $this->assertLastErrorIs(BusinessEntityAddressNotFoundException::class);
    }

    /**
     * @Then I should get an error that only one default billing address is allowed
     */
    public function assertLastErrorIsMultipleDefaultBillingAddresses(): void
    {
        $this->assertLastErrorIs(
            BusinessEntityBillingAddressConstraintException::class,
            BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_BILLING_ADDRESSES
        );
    }

    /**
     * @Then I should get an error that only one default shipping address is allowed
     */
    public function assertLastErrorIsMultipleDefaultShippingAddresses(): void
    {
        $this->assertLastErrorIs(
            BusinessEntityBillingAddressConstraintException::class,
            BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_SHIPPING_ADDRESSES
        );
    }

    private function editAddresses(string $name, bool $billingAddressAsShippingAddress, TableNode $table): void
    {
        $billingAddresses = [];
        $shippingAddresses = [];
        foreach ($table->getColumnsHash() as $row) {
            $address = $this->buildSubmittedAddress($name, $row);
            if ('billing' === $row['side']) {
                $billingAddresses[] = $address;
            } else {
                $shippingAddresses[] = $address;
            }
        }

        try {
            $this->getCommandBus()->handle(
                new SetBusinessEntityAddressesCommand(
                    $this->getBusinessEntityByName($name)->getId(),
                    $billingAddressAsShippingAddress,
                    $billingAddresses,
                    $shippingAddresses,
                    ShopConstraint::shop(self::DEFAULT_SHOP_ID)
                )
            );
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @param array<string, string> $row
     *
     * @return NewAddressData|array{addressId: int, default: bool}
     */
    private function buildSubmittedAddress(string $name, array $row): array
    {
        if ('' === $row['address1']) {
            return [
                'addressId' => $this->getBusinessEntityAddressByAlias(($row['owner'] ?? '') ?: $name, $row['alias'])->getAddressId(),
                'default' => (bool) $row['is_default'],
            ];
        }

        return $this->buildAddress($row);
    }

    /**
     * @param array<string, string> $row
     *
     * @return NewAddressData
     */
    private function buildAddress(array $row): array
    {
        return [
            'alias' => $row['alias'],
            'address1' => $row['address1'],
            'address2' => $row['address2'] ?? null,
            'city' => $row['city'],
            'postcode' => $row['postcode'],
            'countryId' => (int) $row['country_id'],
            'default' => (bool) $row['is_default'],
            'stateId' => isset($row['state_id']) ? (int) $row['state_id'] : null,
            'phone' => $row['phone'] ?? null,
            'phoneMobile' => $row['phone_mobile'] ?? null,
            'dni' => $row['dni'] ?? null,
        ];
    }

    /**
     * @Then I should get an error that a business identifier is missing
     */
    public function assertLastErrorIsMissingBusinessIdentifier(): void
    {
        $this->assertLastErrorIs(
            BusinessEntityIdentifierConstraintException::class,
            BusinessEntityIdentifierConstraintException::MISSING_IDENTIFIER
        );
    }

    /**
     * @Then I should get an error that the same business identifier was added twice
     */
    public function assertLastErrorIsDuplicateBusinessIdentifier(): void
    {
        $this->assertLastErrorIs(
            BusinessEntityIdentifierConstraintException::class,
            BusinessEntityIdentifierConstraintException::DUPLICATE_IDENTIFIER_TYPE
        );
    }

    /**
     * @Then I should get an error that the business identifier type was not found
     */
    public function assertLastErrorIsBusinessIdentifierNotFound(): void
    {
        $this->assertLastErrorIs(BusinessIdentifierNotFoundException::class);
    }

    /**
     * @Given the business identifier type :label is soft deleted
     */
    public function theBusinessIdentifierTypeIsSoftDeleted(string $label): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $businessIdentifier = $entityManager->getRepository(BusinessIdentifier::class)->findOneBy(['label' => $label]);

        Assert::assertNotNull($businessIdentifier, sprintf('Business identifier "%s" was not found.', $label));

        $businessIdentifier->setDeleted(true);
        $entityManager->flush();
    }

    /**
     * @Then the business identifier type :label should not be offered
     */
    public function theBusinessIdentifierTypeShouldNotBeOffered(string $label): void
    {
        $offeredLabels = array_map(
            static fn (BusinessIdentifier $businessIdentifier): string => $businessIdentifier->getLabel(),
            $this->getContainer()
                ->get('doctrine.orm.entity_manager')
                ->getRepository(BusinessIdentifier::class)
                ->findAllNotDeleted()
        );

        Assert::assertContains(self::DEFAULT_BUSINESS_IDENTIFIER_LABEL, $offeredLabels);
        Assert::assertNotContains($label, $offeredLabels);
    }

    /**
     * @Then the following business identifiers should already be used in country :countryId by the business entity :holder:
     */
    public function theBusinessIdentifiersShouldAlreadyBeUsedInCountry(int $countryId, string $holder, TableNode $table): void
    {
        $this->assertDuplicateHolders([$holder], $table, $countryId);
    }

    /**
     * @Then the following business identifiers should not be used in country :countryId by any other business entity:
     */
    public function theBusinessIdentifiersShouldNotBeUsedInCountry(int $countryId, TableNode $table): void
    {
        $this->assertDuplicateHolders([], $table, $countryId);
    }

    /**
     * @Then the following business identifiers of :name should already be used in country :countryId by the business entity :holder:
     */
    public function theBusinessIdentifiersOfShouldAlreadyBeUsedInCountry(string $name, int $countryId, string $holder, TableNode $table): void
    {
        $this->assertDuplicateHolders([$holder], $table, $countryId, $name);
    }

    /**
     * @Then the following business identifiers of :name should not be used in country :countryId by any other business entity:
     */
    public function theBusinessIdentifiersOfShouldNotBeUsedInCountry(string $name, int $countryId, TableNode $table): void
    {
        $this->assertDuplicateHolders([], $table, $countryId, $name);
    }

    /**
     * @Then the following business identifiers of :name should already be used without country by the business entity :holder:
     */
    public function theBusinessIdentifiersOfShouldAlreadyBeUsedWithoutCountry(string $name, string $holder, TableNode $table): void
    {
        $this->assertDuplicateHolders([$holder], $table, null, $name);
    }

    /**
     * @Then the following business identifiers of :name should not be used without country by any other business entity:
     */
    public function theBusinessIdentifiersOfShouldNotBeUsedWithoutCountry(string $name, TableNode $table): void
    {
        $this->assertDuplicateHolders([], $table, null, $name);
    }

    /**
     * @param array<string> $expectedHolders
     */
    private function assertDuplicateHolders(array $expectedHolders, TableNode $table, ?int $countryId, ?string $editedName = null): void
    {
        /** @var array<DuplicateBusinessIdentifier> $duplicates */
        $duplicates = $this->getQueryBus()->handle(new GetDuplicateBusinessIdentifiers(
            $this->buildIdentifiers($table),
            ShopConstraint::shop(self::DEFAULT_SHOP_ID),
            $countryId,
            null === $editedName ? null : $this->getBusinessEntityByName($editedName)->getId()
        ));

        Assert::assertSame(
            $expectedHolders,
            array_map(
                static fn (DuplicateBusinessIdentifier $duplicate): string => $duplicate->getBusinessEntityName(),
                $duplicates
            )
        );
    }

    /**
     * @return array<array{businessIdentifierId: int, value: string}>
     */
    private function buildIdentifiers(TableNode $table): array
    {
        return array_map(
            fn (array $row): array => $this->buildIdentifier($row['label'], $row['value']),
            $table->getColumnsHash()
        );
    }

    /**
     * @return array{businessIdentifierId: int, value: string}
     */
    private function buildIdentifier(string $label, string $value): array
    {
        return ['businessIdentifierId' => $this->resolveBusinessIdentifierId($label), 'value' => $value];
    }

    private function resolveBusinessIdentifierId(string $label): int
    {
        $businessIdentifier = $this->getContainer()
            ->get('doctrine.orm.entity_manager')
            ->getRepository(BusinessIdentifier::class)
            ->findOneBy(['label' => $label]);

        Assert::assertNotNull($businessIdentifier, sprintf('Business identifier "%s" was not found.', $label));

        return $businessIdentifier->getId();
    }

    /**
     * @When I edit the business entity :name with the following details:
     */
    public function iEditTheBusinessEntity(string $name, TableNode $table): void
    {
        $businessEntity = $this->getBusinessEntityByName($name);
        $data = $table->getRowsHash();

        $command = new EditBusinessEntityCommand($businessEntity->getId());

        if (isset($data['name'])) {
            $command->setName($data['name']);
        }

        if (isset($data['legal_name'])) {
            $command->setLegalName($data['legal_name']);
        }

        if (isset($data['external_ref'])) {
            $command->setExternalRef('' === $data['external_ref'] ? null : $data['external_ref']);
        }

        if (isset($data['delivery_authorized'])) {
            $command->setDeliveryAuthorized(PrimitiveUtils::castStringBooleanIntoBoolean($data['delivery_authorized']));
        }

        if (isset($data['status'])) {
            $command->setStatus(BusinessEntityStatus::from($data['status']));
        }

        if (isset($data['customer_group_id'])) {
            $command->setCustomerGroupId((int) $data['customer_group_id']);
        }

        try {
            $this->getCommandBus()->handle($command);
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity :name should have the following details:
     */
    public function businessEntityShouldHaveDetails(string $name, TableNode $table): void
    {
        // Re-read from the database, not from the identity map: without this the assertions would
        // pass on the in-memory entity even if nothing had been flushed.
        $this->getContainer()->get('doctrine.orm.entity_manager')->clear();

        $businessEntity = $this->getBusinessEntityByName($name);
        $data = $table->getRowsHash();

        if (isset($data['name'])) {
            Assert::assertSame($data['name'], $businessEntity->getName());
        }
        if (isset($data['legal_name'])) {
            Assert::assertSame($data['legal_name'], $businessEntity->getLegalName());
        }
        if (isset($data['external_ref'])) {
            // Mirrors the input step: an empty cell means "cleared", i.e. NULL, not an empty string.
            Assert::assertSame('' === $data['external_ref'] ? null : $data['external_ref'], $businessEntity->getExternalRef());
        }
        if (isset($data['delivery_authorized'])) {
            Assert::assertSame(PrimitiveUtils::castStringBooleanIntoBoolean($data['delivery_authorized']), $businessEntity->isDeliveryAuthorized());
        }
        if (isset($data['status'])) {
            Assert::assertSame(BusinessEntityStatus::from($data['status']), $businessEntity->getStatus());
        }
        if (isset($data['customer_group_id'])) {
            Assert::assertSame((int) $data['customer_group_id'], $businessEntity->getIdCustomerGroup());
        }
    }

    /**
     * @When I edit the business entity with id :businessEntityId
     */
    public function iEditTheBusinessEntityWithId(int $businessEntityId): void
    {
        try {
            $this->getCommandBus()->handle(
                (new EditBusinessEntityCommand($businessEntityId))->setName('Missing')
            );
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then the business entity :name should be editable with the following details:
     */
    public function businessEntityShouldBeEditableWithDetails(string $name, TableNode $table): void
    {
        $businessEntityId = $this->getBusinessEntityByName($name)->getId();
        $data = $table->getRowsHash();

        /** @var EditableBusinessEntity $editableBusinessEntity */
        $editableBusinessEntity = $this->getQueryBus()->handle(new GetBusinessEntityForEditing($businessEntityId));

        Assert::assertSame($name, $editableBusinessEntity->getName());

        if (isset($data['legal_name'])) {
            Assert::assertSame($data['legal_name'], $editableBusinessEntity->getLegalName());
        }
        if (isset($data['external_ref'])) {
            Assert::assertSame('' === $data['external_ref'] ? null : $data['external_ref'], $editableBusinessEntity->getExternalRef());
        }
        if (isset($data['delivery_authorized'])) {
            Assert::assertSame(PrimitiveUtils::castStringBooleanIntoBoolean($data['delivery_authorized']), $editableBusinessEntity->isDeliveryAuthorized());
        }
        if (isset($data['status'])) {
            Assert::assertSame(BusinessEntityStatus::from($data['status']), $editableBusinessEntity->getStatus());
        }
        if (isset($data['customer_group_id'])) {
            Assert::assertSame((int) $data['customer_group_id'], $editableBusinessEntity->getCustomerGroupId());
        }
    }

    /**
     * @Then the business entity :name should be editable with the following addresses:
     */
    public function businessEntityShouldBeEditableWithAddresses(string $name, TableNode $table): void
    {
        /** @var EditableBusinessEntity $editableBusinessEntity */
        $editableBusinessEntity = $this->getQueryBus()->handle(
            new GetBusinessEntityForEditing($this->getBusinessEntityByName($name)->getId())
        );

        $actual = [];
        foreach ($editableBusinessEntity->getAddressValues() as $addressValue) {
            $address = new Address($addressValue['id_address']);
            $actual[] = [$address->alias, $addressValue['address_type']->value, $addressValue['is_default']];
        }

        $this->assertSameAddresses($table, $actual);
    }

    /**
     * Back-dates updated_at through DQL so the refresh performed by the edit becomes measurable:
     * the column has second precision, so creating and editing within the same second would make a
     * comparison against created_at non-deterministic. DQL also bypasses the PreUpdate callback,
     * which a plain flush would let overwrite the back-dated value.
     *
     * @Given the business entity :name was last updated an hour ago
     */
    public function businessEntityWasLastUpdatedAnHourAgo(string $name): void
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');

        $entityManager
            ->createQuery(sprintf('UPDATE %s be SET be.updatedAt = :updatedAt WHERE be.id = :id', BusinessEntity::class))
            ->setParameter('updatedAt', new DateTime('-1 hour'))
            ->setParameter('id', $this->getBusinessEntityByName($name)->getId())
            ->execute();

        $entityManager->clear();
    }

    /**
     * @Then the business entity :name should have a refreshed updated_at
     */
    public function businessEntityShouldHaveRefreshedUpdatedAt(string $name): void
    {
        $this->getContainer()->get('doctrine.orm.entity_manager')->clear();

        Assert::assertGreaterThan(
            new DateTime('-1 minute'),
            $this->getBusinessEntityByName($name)->getUpdatedAt(),
            'The updated_at timestamp was not refreshed by the edit.'
        );
    }

    /**
     * @Then the address change of the business entity :name should be logged
     */
    public function assertAddressChangeIsLogged(string $name): void
    {
        $logCount = $this->getContainer()->get('doctrine.orm.entity_manager')->getConnection()
            ->createQueryBuilder()
            ->select('COUNT(*)')
            ->from(_DB_PREFIX_ . 'log', 'l')
            ->where('l.object_type = :objectType')
            ->andWhere('l.object_id = :objectId')
            ->andWhere('l.message LIKE :message')
            ->setParameter('objectType', 'BusinessEntity')
            ->setParameter('objectId', $this->getBusinessEntityByName($name)->getId())
            ->setParameter('message', 'Business entity updated successfully {"addresses":%')
            ->executeQuery()
            ->fetchOne();

        Assert::assertSame(1, (int) $logCount);
    }

    /**
     * @When I delete the business entity :name
     */
    public function iDeleteTheBusinessEntity(string $name)
    {
        $businessEntity = $this->getBusinessEntityByName($name);

        try {
            $this->getCommandBus()->handle(new DeleteBusinessEntityCommand($businessEntity->getId()));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete the business entities :names
     */
    public function iBulkDeleteTheBusinessEntities(string $names)
    {
        $ids = [];
        foreach (array_map('trim', explode(',', $names)) as $name) {
            $ids[] = $this->getBusinessEntityByName($name)->getId();
        }

        try {
            $this->getCommandBus()->handle(new BulkDeleteBusinessEntityCommand($ids));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete the business entities :names together with the unknown ids :ids
     */
    public function iBulkDeleteTheBusinessEntitiesTogetherWithUnknownIds(string $names, string $ids): void
    {
        $businessEntityIds = [];
        foreach (array_map('trim', explode(',', $names)) as $name) {
            $businessEntityIds[] = $this->getBusinessEntityByName($name)->getId();
        }
        foreach (array_map('trim', explode(',', $ids)) as $id) {
            $businessEntityIds[] = (int) $id;
        }

        try {
            $this->getCommandBus()->handle(new BulkDeleteBusinessEntityCommand($businessEntityIds));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete the business entities with ids :ids
     */
    public function iBulkDeleteTheBusinessEntitiesWithIds(string $ids): void
    {
        $businessEntityIds = array_map('intval', array_map('trim', explode(',', $ids)));

        try {
            $this->getCommandBus()->handle(new BulkDeleteBusinessEntityCommand($businessEntityIds));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete an empty selection of business entities
     */
    public function iBulkDeleteAnEmptySelection(): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteBusinessEntityCommand([]));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get a bulk delete error reporting :count failure(s)
     */
    public function assertLastErrorIsBulkDeleteWithFailures(int $count): void
    {
        /** @var BulkDeleteBusinessEntityException $exception */
        $exception = $this->assertLastErrorIs(BulkDeleteBusinessEntityException::class);

        Assert::assertCount(
            $count,
            $exception->getExceptions(),
            sprintf('Expected the bulk delete to report %d failure(s)', $count)
        );
    }

    /**
     * @Then the business entity :name should be soft deleted
     */
    public function businessEntityShouldBeSoftDeleted(string $name)
    {
        $businessEntityId = $this->getBusinessEntityByName($name)->getId();

        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->clear();

        $deleted = (bool) $entityManager->getConnection()->fetchOne(
            'SELECT deleted FROM ' . _DB_PREFIX_ . 'business_entity WHERE id_business_entity = ?',
            [$businessEntityId]
        );

        Assert::assertTrue(
            $deleted,
            sprintf('Business entity "%s" was expected to be soft deleted in database', $name)
        );
    }

    /**
     * @Then the business entity :name should not be deleted
     */
    public function businessEntityShouldNotBeDeleted(string $name)
    {
        $businessEntityId = $this->getBusinessEntityByName($name)->getId();

        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->clear();

        $deleted = (bool) $entityManager->getConnection()->fetchOne(
            'SELECT deleted FROM ' . _DB_PREFIX_ . 'business_entity WHERE id_business_entity = ?',
            [$businessEntityId]
        );

        Assert::assertFalse(
            $deleted,
            sprintf('Business entity "%s" was not expected to be deleted in database', $name)
        );
    }

    /**
     * @Then the business entity :name should no longer be returned by the repository
     */
    public function businessEntityShouldNoLongerBeReturnedByTheRepository(string $name)
    {
        $businessEntityId = $this->getBusinessEntityByName($name)->getId();

        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        /** @var BusinessEntity|null $businessEntity */
        $businessEntity = $entityManager->getRepository(BusinessEntity::class)->findById($businessEntityId);

        Assert::assertNull(
            $businessEntity,
            sprintf('Business entity "%s" should no longer be returned by the repository', $name)
        );
    }

    /**
     * @When I delete the business entity with id :businessEntityId
     */
    public function iDeleteTheBusinessEntityWithId(int $businessEntityId): void
    {
        try {
            $this->getCommandBus()->handle(new DeleteBusinessEntityCommand($businessEntityId));
        } catch (BusinessEntityException $e) {
            $this->setLastException($e);
        }
    }

    private function getBusinessEntityByName(string $name): BusinessEntity
    {
        $entityManager = $this->getContainer()->get('doctrine.orm.entity_manager');
        $repository = $entityManager->getRepository(BusinessEntity::class);

        /** @var BusinessEntity|null $businessEntity */
        $businessEntity = $repository->findOneBy(['name' => $name]);

        Assert::assertNotNull($businessEntity, sprintf('Business entity with name "%s" not found', $name));

        return $businessEntity;
    }

    private function getBusinessEntityAddressByAlias(string $businessEntityName, string $alias): BusinessEntityAddress
    {
        $businessEntity = $this->getBusinessEntityByName($businessEntityName);

        foreach ($businessEntity->getBusinessEntityAddresses() as $businessEntityAddress) {
            /** @var BusinessEntityAddress $businessEntityAddress */
            $address = new Address($businessEntityAddress->getAddressId());
            if (Validate::isLoadedObject($address) && $address->alias === $alias) {
                return $businessEntityAddress;
            }
        }

        Assert::fail(sprintf('Address with alias "%s" not found for business entity "%s"', $alias, $businessEntityName));
    }

    /**
     * @param array<array{string, string, bool}> $actual
     */
    private function assertSameAddresses(TableNode $table, array $actual): void
    {
        $expected = [];
        foreach ($table->getColumnsHash() as $row) {
            $expected[] = [$row['alias'], $row['type'], PrimitiveUtils::castStringBooleanIntoBoolean($row['is_default'])];
        }

        sort($expected);
        sort($actual);

        Assert::assertSame($expected, $actual);
    }
}

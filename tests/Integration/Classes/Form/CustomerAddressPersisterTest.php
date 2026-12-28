<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Form;

use Address;
use AdminController;
use Cache;
use Cart;
use Context;
use Customer;
use CustomerAddressPersister;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use FrontController;
use Module;
use PrestaShop\PrestaShop\Adapter\Address\AddressExtraPropertiesCopier;
use PrestaShop\PrestaShop\Adapter\Address\CommandHandler\EditCustomerAddressHandler;
use PrestaShop\PrestaShop\Adapter\Container\LegacyContainerBuilder;
use PrestaShop\PrestaShop\Adapter\ContainerBuilder;
use PrestaShop\PrestaShop\Adapter\Environment;
use PrestaShop\PrestaShop\Core\Domain\Address\Command\EditCustomerAddressCommand;
use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressException;
use PrestaShop\PrestaShop\Core\Domain\Address\Exception\CannotAddAddressException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinition;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionRepositoryInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinitionShopFilterInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyRegistryInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyType;
use PrestaShop\PrestaShop\Core\ExtraProperty\Value\ExtraPropertyWriterInterface;
use PrestaShopException;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Utility\AddressCopyTestHooks;
use Tests\Resources\DatabaseDump;
use Tests\TestCase\SymfonyIntegrationTestCase;

final class CustomerAddressPersisterTest extends SymfonyIntegrationTestCase
{
    private Connection $connection;
    private ExtraPropertyRegistryInterface $registry;
    private int $originalAddressId;
    private int $orderId;
    private Cart $cart;
    private CustomerAddressPersister $persister;
    private ?Module $hookModule = null;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->client->getContainer();
        $this->connection = $container->get('doctrine.dbal.default_connection');
        $this->assertSame(_DB_NAME_, $this->connection->getDatabase());
        $this->registry = $container->get(ExtraPropertyRegistryInterface::class);
        foreach (self::definitions() as $definition) {
            $this->registry->register($definition);
        }

        $order = $this->connection->fetchAssociative('SELECT id_order, id_address_invoice FROM ' . _DB_PREFIX_ . 'orders ORDER BY id_order LIMIT 1');
        $this->assertNotFalse($order);
        $this->orderId = (int) $order['id_order'];
        $addressData = $this->connection->fetchAssociative(
            'SELECT * FROM ' . _DB_PREFIX_ . 'address WHERE id_address = :id',
            ['id' => $order['id_address_invoice']]
        );
        $this->assertNotFalse($addressData);
        unset($addressData['id_address']);
        $addressData['deleted'] = 0;
        $this->connection->insert(_DB_PREFIX_ . 'address', $addressData);
        $this->originalAddressId = (int) $this->connection->lastInsertId();
        $this->connection->update(_DB_PREFIX_ . 'orders', [
            'id_address_invoice' => $this->originalAddressId,
        ], ['id_order' => $this->orderId]);

        $container->get(ExtraPropertyWriterInterface::class)->writeAll('address', 'id_address', $this->originalAddressId, [
            'addresscopytest' => ['flag' => true, 'note' => 'original note', 'hidden' => 'private value'],
            '_core' => ['address_copy_nullable' => 'original core value'],
        ], ShopConstraint::allShops());

        $context = Context::getContext();
        $context->container = $container;
        $context->controller = $this->createStub(FrontController::class);
        $context->controller->controller_type = 'front';
        $context->customer = new Customer((int) $addressData['id_customer']);
        $this->cart = new Cart();
        $this->cart->id_customer = (int) $context->customer->id;
        $this->cart->id_lang = (int) $context->language->id;
        $this->cart->id_currency = (int) $context->currency->id;
        $this->cart->id_shop = (int) $context->shop->id;
        $this->cart->id_shop_group = (int) $context->shop->id_shop_group;
        $this->cart->id_address_delivery = $this->originalAddressId;
        $this->cart->id_address_invoice = $this->originalAddressId;
        $this->assertTrue((bool) $this->cart->save());
        $context->cart = $this->cart;
        $this->persister = new CustomerAddressPersister(
            $context->customer, $this->cart, 'address-copy-token', $container->get(AddressExtraPropertiesCopier::class)
        );
    }

    protected function tearDown(): void
    {
        try {
            AddressCopyTestHooks::$beforeAdd = null;
            AddressCopyTestHooks::$afterAdd = null;
            if (null !== $this->hookModule) {
                $this->hookModule->uninstall();
                Module::resetStaticCache();
                Cache::clean('*');
            }
            if (isset($this->registry)) {
                foreach (self::definitions() as $definition) {
                    $this->registry->unregister($definition, true);
                }
            }
        } finally {
            try {
                DatabaseDump::restoreAllTables();
            } finally {
                parent::tearDown();
            }
        }
    }

    public function testUsedAddressPreservesHiddenPropertiesAndExplicitChanges(): void
    {
        $persister = new CustomerAddressPersister(Context::getContext()->customer, $this->cart, 'address-copy-token');
        $originalValues = $this->readStoredValues($this->originalAddressId);
        $address = new Address($this->originalAddressId);
        $this->assertFalse(isset($address->extra_properties['addresscopytest']['hidden']));
        $address->extra_properties['addresscopytest']['flag'] = false;
        $address->extra_properties['addresscopytest']['note'] = '';
        $address->extra_properties['_core']['address_copy_nullable'] = null;

        $this->assertTrue($persister->save($address, 'address-copy-token'));
        $this->assertNotSame($this->originalAddressId, (int) $address->id);
        $this->assertSame([
            'addresscopytest_flag' => 0,
            'addresscopytest_note' => '',
            'addresscopytest_hidden' => 'private value',
            'address_copy_nullable' => null,
        ], $this->readStoredValues((int) $address->id));
        $this->assertSame($originalValues, $this->readStoredValues($this->originalAddressId));
        $this->assertSame((int) $address->id, (int) $this->cart->id_address_delivery);
        $this->assertSame((int) $address->id, (int) $this->cart->id_address_invoice);
        $this->assertOriginalOrderStillUsesTheOriginalAddress();
        $reloaded = new Address((int) $address->id);
        $this->assertFalse(isset($reloaded->extra_properties['addresscopytest']['hidden']));
    }

    /**
     * @dataProvider getFailureStages
     */
    public function testCopyFailuresKeepTheOriginalAddressAndReferences(string $failureStage): void
    {
        $container = $this->client->getContainer();
        $originalValues = $this->readStoredValues($this->originalAddressId);
        $originalCount = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'address');
        $writer = $container->get(ExtraPropertyWriterInterface::class);
        $connection = $this->connection;
        if ($failureStage === 'read') {
            $connection = $this->createMock(Connection::class);
            $connection->method('quoteIdentifier')->willReturnArgument(0);
            $connection->method('fetchAssociative')->willThrowException(new DBALException('Simulated address copy read failure'));
        } else {
            $writer = $this->createMock(ExtraPropertyWriterInterface::class);
            $writer->method('writeAll')->willThrowException(new DBALException('Simulated address copy write failure'));
        }
        $copier = new AddressExtraPropertiesCopier(
            $connection,
            _DB_PREFIX_,
            $container->get(ExtraPropertyDefinitionRepositoryInterface::class),
            $container->get(ExtraPropertyDefinitionShopFilterInterface::class),
            $writer,
            new NullLogger()
        );
        $this->persister = new CustomerAddressPersister(Context::getContext()->customer, $this->cart, 'address-copy-token', $copier);
        $address = new Address($this->originalAddressId);

        $this->assertFalse($this->persister->save($address, 'address-copy-token'));
        $this->assertSame(0, (int) $this->connection->fetchOne(
            'SELECT deleted FROM ' . _DB_PREFIX_ . 'address WHERE id_address = :id',
            ['id' => $this->originalAddressId]
        ));
        $this->assertSame($originalValues, $this->readStoredValues($this->originalAddressId));
        $this->assertSame($this->originalAddressId, (int) $this->cart->id_address_delivery);
        $this->assertSame($this->originalAddressId, (int) $this->cart->id_address_invoice);
        $this->assertOriginalOrderStillUsesTheOriginalAddress();
        $this->assertSame($this->originalAddressId, (int) $address->id);
        $this->assertSame($originalCount, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'address'));

        // Retry through the persister on the same instance, rebuilding the snapshot.
        $this->persister = new CustomerAddressPersister(
            Context::getContext()->customer,
            $this->cart,
            'address-copy-token',
            $container->get(AddressExtraPropertiesCopier::class)
        );
        $this->assertTrue($this->persister->save($address, 'address-copy-token'));
        $this->assertNotSame($this->originalAddressId, (int) $address->id);
        $this->assertSame($originalValues, $this->readStoredValues((int) $address->id));
    }

    public function testHooksSeeTheCopyAndTheirChangesSurviveNestedSavesAndOverrides(): void
    {
        $this->installHookModule();
        $originalValues = $this->readStoredValues($this->originalAddressId);
        $beforeCalls = $afterCalls = 0;
        AddressCopyTestHooks::$beforeAdd = static function (Address $address) use (&$beforeCalls): void {
            ++$beforeCalls;
            $address->extra_properties['addresscopytest']['flag'] = false;
            $address->extra_properties['addresscopytest']['note'] = '';
            $address->extra_properties['_core']['address_copy_nullable'] = null;
        };
        AddressCopyTestHooks::$afterAdd = function (Address $address) use (&$afterCalls): void {
            ++$afterCalls;
            $this->assertSame([
                'addresscopytest_flag' => 0,
                'addresscopytest_note' => '',
                'addresscopytest_hidden' => 'private value',
                'address_copy_nullable' => null,
            ], $this->readStoredValues((int) $address->id));
            $this->assertFalse(isset($address->extra_properties['addresscopytest']['hidden']));
            $this->client->getContainer()->get(ExtraPropertyWriterInterface::class)->writeAll(
                'address', 'id_address', (int) $address->id,
                ['addresscopytest' => ['hidden' => 'saved by AddAfter']],
                ShopConstraint::allShops()
            );
            $address->extra_properties['addresscopytest']['note'] = 'nested save';
            $this->assertTrue((bool) $address->save());
        };
        $address = new AddressWithParentPersistence($this->originalAddressId);

        $this->assertTrue($this->persister->save($address, 'address-copy-token'));
        $this->assertSame(1, $beforeCalls);
        $this->assertSame(1, $afterCalls);
        $this->assertSame(2, $address->persistenceCalls);
        $values = $this->readStoredValues((int) $address->id);
        $this->assertSame('saved by AddAfter', $values['addresscopytest_hidden']);
        $this->assertSame('nested save', $values['addresscopytest_note']);
        $this->assertSame($originalValues, $this->readStoredValues($this->originalAddressId));
    }

    /**
     * @dataProvider getNestedSaveFailures
     */
    public function testAddBeforeNestedSavesLeaveTheSnapshotToTheOuterSave(bool $failNestedSave): void
    {
        $this->installHookModule();
        $originalValues = $this->readStoredValues($this->originalAddressId);
        $insideNestedSave = false;
        $nestedSaveHandled = false;
        AddressCopyTestHooks::$beforeAdd = function (Address $address) use ($failNestedSave, &$insideNestedSave, &$nestedSaveHandled): void {
            if ($insideNestedSave) {
                return;
            }

            // A nested preparation must not replace the outer operation's snapshot.
            try {
                $address->prepareExtraPropertiesForDuplication($this->client->getContainer()->get(AddressExtraPropertiesCopier::class));
                $this->fail('An active save must retain ownership of its prepared snapshot.');
            } catch (AddressException $exception) {
                $this->assertSame('Cannot prepare address duplication during an active save.', $exception->getMessage());
            }

            $insideNestedSave = true;
            $firstname = $address->firstname;
            $id = $address->id;
            $primaryId = $address->id_address;
            try {
                $address->extra_properties['addresscopytest']['flag'] = false;
                $address->extra_properties['addresscopytest']['note'] = '';
                $address->extra_properties['_core']['address_copy_nullable'] = null;
                if ($failNestedSave) {
                    $address->firstname = '';
                    try {
                        $address->save();
                        $this->fail('The nested save must fail validation.');
                    } catch (PrestaShopException) {
                        $this->assertNull($address->id);
                    }
                } else {
                    $this->assertTrue((bool) $address->save());
                    // This update must not consume the outer snapshot either.
                    $this->assertTrue((bool) $address->save());
                    $this->assertNull($this->readStoredValues((int) $address->id)['addresscopytest_hidden']);
                }
                $nestedSaveHandled = true;
            } finally {
                $address->firstname = $firstname;
                // Resume the outer insert after the hook's independent save attempt.
                $address->id = $id;
                $address->id_address = $primaryId;
                $insideNestedSave = false;
            }
        };
        $address = new Address($this->originalAddressId);

        $this->assertTrue($this->persister->save($address, 'address-copy-token'));
        $this->assertTrue($nestedSaveHandled);
        $this->assertSame([
            'addresscopytest_flag' => 0,
            'addresscopytest_note' => '',
            'addresscopytest_hidden' => 'private value',
            'address_copy_nullable' => null,
        ], $this->readStoredValues((int) $address->id));
        $this->assertSame($originalValues, $this->readStoredValues($this->originalAddressId));
        $this->assertOriginalOrderStillUsesTheOriginalAddress();
    }

    public static function getNestedSaveFailures(): iterable
    {
        yield 'caught validation failure in AddBefore' => [true];
        yield 'successful add and update in AddBefore' => [false];
    }

    public function testValidationFailureClearsThePreparedCopy(): void
    {
        $address = new Address($this->originalAddressId);
        $address->prepareExtraPropertiesForDuplication($this->client->getContainer()->get(AddressExtraPropertiesCopier::class));
        $address->id = $address->id_address = null;
        $firstname = $address->firstname;
        $address->firstname = '';
        try {
            $address->save();
            $this->fail('Invalid address must fail before persistence.');
        } catch (PrestaShopException) {
            $this->assertNull($address->id);
        }
        $address->firstname = $firstname;
        $this->assertTrue((bool) $address->save());
        $this->assertFalse($this->connection->fetchOne(
            'SELECT id_address FROM ' . _DB_PREFIX_ . 'address_extra WHERE id_address = :id',
            ['id' => $address->id]
        ));
    }

    public function testBackOfficeCopyFailurePreservesTheOriginalAndStillRunsAddAfter(): void
    {
        $this->installHookModule();
        $afterCalls = 0;
        $replacementId = null;
        $container = $this->client->getContainer();
        $nativeWriter = $container->get(ExtraPropertyWriterInterface::class);
        AddressCopyTestHooks::$afterAdd = static function (Address $address) use (&$afterCalls, &$replacementId, $nativeWriter): void {
            ++$afterCalls;
            $replacementId = (int) $address->id;
            $nativeWriter->writeAll(
                'address',
                'id_address',
                $replacementId,
                ['addresscopytest' => ['note' => 'written by AddAfter']],
                ShopConstraint::allShops()
            );
        };
        $writer = $this->createMock(ExtraPropertyWriterInterface::class);
        $writer->expects($this->once())->method('writeAll')->willThrowException(new DBALException('Copy failed'));
        $copier = new AddressExtraPropertiesCopier(
            $this->connection, _DB_PREFIX_,
            $container->get(ExtraPropertyDefinitionRepositoryInterface::class),
            $container->get(ExtraPropertyDefinitionShopFilterInterface::class),
            $writer, new NullLogger()
        );
        $originalValues = $this->readStoredValues($this->originalAddressId);
        Context::getContext()->controller = $this->createStub(AdminController::class);
        Context::getContext()->controller->controller_type = 'admin';
        try {
            (new EditCustomerAddressHandler($copier))->handle(new EditCustomerAddressCommand($this->originalAddressId));
            $this->fail('Copy failure must be reported to the back office.');
        } catch (CannotAddAddressException) {
            $this->assertSame(1, $afterCalls);
            $this->assertNotNull($replacementId);
            foreach (['address', 'address_extra'] as $table) {
                $this->assertFalse($this->connection->fetchOne(
                    'SELECT id_address FROM ' . _DB_PREFIX_ . $table . ' WHERE id_address = :id',
                    ['id' => $replacementId]
                ));
            }
            $this->assertSame(0, (int) $this->connection->fetchOne(
                'SELECT deleted FROM ' . _DB_PREFIX_ . 'address WHERE id_address = :id',
                ['id' => $this->originalAddressId]
            ));
            $this->assertSame($originalValues, $this->readStoredValues($this->originalAddressId));
            $this->assertOriginalOrderStillUsesTheOriginalAddress();
            $this->assertSame($this->originalAddressId, (int) $this->cart->id_address_invoice);
            $this->assertSame($this->originalAddressId, (int) $this->cart->id_address_delivery);
        }
    }

    public function testLegacyFrontContainerProvidesTheCopierWithTheTestConnection(): void
    {
        $cacheDirectory = sys_get_temp_dir() . '/prestashop-address-copy-' . bin2hex(random_bytes(8));
        $environment = $this->getMockBuilder(Environment::class)
            ->setConstructorArgs([true, 'test', 'front'])
            ->onlyMethods(['getCacheDir'])
            ->getMock();
        $environment->method('getCacheDir')->willReturn($cacheDirectory);
        try {
            $container = (new ContainerBuilder($environment))->buildContainer('front');
            $this->assertInstanceOf(LegacyContainerBuilder::class, $container);
            $this->assertSame('front', $container->getParameter('kernel.app_id'));
            // Replace the unused DBAL factory before resolving any extra-property service.
            $this->assertFalse($container->initialized('doctrine.dbal.default_connection'));
            $container->removeDefinition('doctrine.dbal.default_connection');
            $container->set('doctrine.dbal.default_connection', $this->connection);
            $this->assertSame($this->connection, $container->get('doctrine.dbal.default_connection'));
            $this->assertSame(_DB_NAME_, $container->get('doctrine.dbal.default_connection')->getDatabase());
            $this->assertSame(_DB_PREFIX_, $container->getParameter('database_prefix'));
            $this->assertInstanceOf(AddressExtraPropertiesCopier::class, $container->get(AddressExtraPropertiesCopier::class));
        } finally {
            (new Filesystem())->remove($cacheDirectory);
        }
    }

    private function installHookModule(): void
    {
        $module = Module::getInstanceByName('addresscopytest');
        $this->assertInstanceOf(Module::class, $module);
        $this->hookModule = $module;
        $this->assertTrue($module->install());
        Cache::clean('*');
    }

    public static function getFailureStages(): iterable
    {
        yield 'read before creation' => ['read'];
        yield 'copy before deleting the original' => ['write'];
    }

    private function assertOriginalOrderStillUsesTheOriginalAddress(): void
    {
        $this->assertSame($this->originalAddressId, (int) $this->connection->fetchOne(
            'SELECT id_address_invoice FROM ' . _DB_PREFIX_ . 'orders WHERE id_order = :id',
            ['id' => $this->orderId]
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function readStoredValues(int $addressId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT addresscopytest_flag, addresscopytest_note, addresscopytest_hidden, address_copy_nullable'
            . ' FROM ' . _DB_PREFIX_ . 'address_extra WHERE id_address = :id',
            ['id' => $addressId]
        );
        $this->assertNotFalse($row);
        $this->assertNotNull($row['addresscopytest_flag']);
        $row['addresscopytest_flag'] = (int) $row['addresscopytest_flag'];

        return $row;
    }

    /**
     * @return list<ExtraPropertyDefinition>
     */
    private static function definitions(): array
    {
        return [
            new ExtraPropertyDefinition('address', 'flag', type: ExtraPropertyType::BOOL, moduleName: 'addresscopytest', displayFront: true),
            new ExtraPropertyDefinition('address', 'note', moduleName: 'addresscopytest', displayFront: true),
            new ExtraPropertyDefinition('address', 'hidden', moduleName: 'addresscopytest'),
            new ExtraPropertyDefinition('address', 'address_copy_nullable', displayFront: true),
        ];
    }
}

/**
 * An override delegating to parent must keep its place in the persistence pipeline.
 */
final class AddressWithParentPersistence extends Address
{
    public int $persistenceCalls = 0;

    protected function persistExtraProperties(): bool
    {
        ++$this->persistenceCalls;

        return parent::persistExtraProperties();
    }
}

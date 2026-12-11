<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Sell\Customer\Address;

use Country;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyDefinition;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyRegistryInterface;
use PrestaShop\PrestaShop\Core\ExtraProperty\Definition\ExtraPropertyType;
use PrestaShop\PrestaShop\Core\ExtraProperty\Value\ExtraPropertyWriterInterface;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Integration\Core\Form\IdentifiableObject\Handler\FormHandlerChecker;
use Tests\Integration\PrestaShopBundle\Controller\FormGridControllerTestCase;
use Tests\Integration\PrestaShopBundle\Controller\TestEntityDTO;
use Tests\Resources\DatabaseDump;
use Tests\Resources\Resetter\ConfigurationResetter;

class AddressControllerTest extends FormGridControllerTestCase
{
    private int $countryId;

    /**
     * {@inheritDoc}
     */
    public function setUp(): void
    {
        parent::setUp();

        // We get the country ID for Lithuania, and we configure this country as the default one so the controller will
        // generate a form adapted to this country (especially regarding states selector)
        $this->countryId = Country::getByIso('LT');
        $configuration = $this->client->getContainer()->get(ConfigurationInterface::class);
        $configuration->set('PS_COUNTRY_DEFAULT', $this->countryId);
    }

    /**
     * {@inheritDoc}
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        ConfigurationResetter::resetConfiguration();
    }

    public function testIndex(): int
    {
        $adresses = $this->getEntitiesFromGrid();
        $this->assertNotEmpty($adresses);

        return $adresses->count();
    }

    /**
     * @depends testIndex
     *
     * @param int $initialEntityCount
     *
     * @return int
     */
    public function testCreate(int $initialEntityCount): int
    {
        $this->client->disableReboot();

        // First create address
        $formData = [
            'customer_address[customer_email]' => 'pub@prestashop.com',
            'customer_address[alias]' => 'create_alias',
            'customer_address[first_name]' => 'createfirstname',
            'customer_address[last_name]' => 'createlastname',
            'customer_address[address1]' => 'createaddress1',
            'customer_address[postcode]' => '11111',
            'customer_address[city]' => 'createcity',
            'customer_address[id_country]' => $this->countryId,
        ];
        $addressId = $this->createEntityFromPage($formData);

        // Check that there is one more address in the list
        $newAddresses = $this->getEntitiesFromGrid();
        $this->assertCount($initialEntityCount + 1, $newAddresses);
        $this->assertCollectionContainsEntity($newAddresses, $addressId);

        // Email is only used for initial association, but not editable after
        unset($formData['customer_address[customer_email]']);
        $this->assertFormValuesFromPage(
            ['addressId' => $addressId],
            $formData
        );

        return $addressId;
    }

    /**
     * @depends testCreate
     *
     * @param int $addressId
     *
     * @return int
     */
    public function testEdit(int $addressId): int
    {
        $this->client->disableReboot();

        // First update the address with a few data
        $formData = [
            'customer_address[alias]' => 'edit_alias',
            'customer_address[first_name]' => 'editfirstname',
            'customer_address[last_name]' => 'editlastname',
            'customer_address[address1]' => 'editaddress1',
            'customer_address[postcode]' => '11111',
            'customer_address[city]' => 'editcity',
            'customer_address[id_country]' => $this->countryId,
        ];

        $this->editEntityFromPage(['addressId' => $addressId], $formData);

        // Then check that it was correctly updated
        $this->assertFormValuesFromPage(
            ['addressId' => $addressId],
            $formData
        );

        return $addressId;
    }

    /**
     * @depends testEdit
     *
     * @param int $addressId
     *
     * @return int
     */
    public function testFilters(int $addressId): int
    {
        $gridFilters = [
            ['address[id_address]' => $addressId],
            ['address[firstname]' => 'editfirstname'],
            ['address[lastname]' => 'editlastname'],
            ['address[address1]' => 'editaddress1'],
            ['address[postcode]' => '11111'],
            ['address[city]' => 'editcity'],
            ['address[id_country]' => $this->countryId],
        ];

        foreach ($gridFilters as $testFilter) {
            $addresses = $this->getFilteredEntitiesFromGrid($testFilter);
            $this->assertGreaterThanOrEqual(1, count($addresses), sprintf(
                'Expected at least one address with filters %s',
                var_export($testFilter, true)
            ));
            $this->assertCollectionContainsEntity($addresses, $addressId);
        }

        return $addressId;
    }

    /**
     * @depends testFilters
     *
     * @param int $addressId
     */
    public function testDelete(int $addressId): void
    {
        $this->client->disableReboot();

        $addresses = $this->getEntitiesFromGrid();
        $initialEntityCount = $addresses->count();

        $this->deleteEntityFromPage('admin_addresses_delete', ['addressId' => $addressId]);

        $newAddresses = $this->getEntitiesFromGrid();
        $this->assertCount($initialEntityCount - 1, $newAddresses);
    }

    public function testEditOrderAddressPersistsExtraPropertiesOnTheNewAddress(): void
    {
        $this->client->disableReboot();
        $container = $this->client->getContainer();
        $connection = $container->get('doctrine.dbal.default_connection');
        $registry = $container->get(ExtraPropertyRegistryInterface::class);
        $definition = new ExtraPropertyDefinition(
            entityName: 'address',
            propertyName: 'issue43766_boolean',
            type: ExtraPropertyType::BOOL,
            associatedForms: ['customer_address'],
            labelWording: 'Issue 43766 boolean',
        );
        $registry->register($definition);

        try {
            // Use an existing order and an unrelated address with the same numeric id.
            $order = $connection->fetchAssociative(
                'SELECT o.id_order, o.id_address_invoice FROM ' . _DB_PREFIX_ . 'orders o'
                . ' INNER JOIN ' . _DB_PREFIX_ . 'address a ON a.id_address = o.id_order'
                . ' ORDER BY o.id_order LIMIT 1'
            );
            $this->assertNotFalse($order);
            $orderId = (int) $order['id_order'];
            $addressData = $connection->fetchAssociative(
                'SELECT * FROM ' . _DB_PREFIX_ . 'address WHERE id_address = :id',
                ['id' => $order['id_address_invoice']]
            );
            $this->assertNotFalse($addressData);
            unset($addressData['id_address']);
            $addressData['deleted'] = 0;
            $connection->insert(_DB_PREFIX_ . 'address', $addressData);
            $originalAddressId = (int) $connection->lastInsertId();
            $this->assertNotSame($orderId, $originalAddressId);
            $connection->update(_DB_PREFIX_ . 'orders', [
                'id_address_invoice' => $originalAddressId,
            ], ['id_order' => $orderId]);

            $writer = $container->get(ExtraPropertyWriterInterface::class);
            foreach ([$originalAddressId, $orderId] as $addressId) {
                $writer->writeAll('address', 'id_address', $addressId, [
                    '_core' => ['issue43766_boolean' => true],
                ], ShopConstraint::allShops());
            }

            $url = $this->router->generate('admin_order_addresses_edit', [
                'orderId' => $orderId,
                'addressType' => 'invoice',
            ]);
            $this->fillAndSubmitEntityForm($url, [
                'customer_address[' . $definition->getFieldName() . ']' => false,
            ], $this->getEditSubmitButtonSelector());
            $this->assertResponseRedirects($this->router->generate('admin_orders_view', ['orderId' => $orderId]));

            $newAddressId = (int) $connection->fetchOne(
                'SELECT id_address_invoice FROM ' . _DB_PREFIX_ . 'orders WHERE id_order = :id',
                ['id' => $orderId]
            );
            $this->assertNotSame($originalAddressId, $newAddressId);
            $this->assertNotSame($orderId, $newAddressId);

            // Check actual rows, not reader defaults, so a missing write cannot pass as false.
            foreach ([$newAddressId => 0, $originalAddressId => 1, $orderId => 1] as $addressId => $expectedValue) {
                $value = $connection->fetchOne(
                    'SELECT issue43766_boolean FROM ' . _DB_PREFIX_ . 'address_extra WHERE id_address = :id',
                    ['id' => $addressId]
                );
                $this->assertNotFalse($value);
                $this->assertSame($expectedValue, (int) $value);
            }
        } finally {
            try {
                $registry->unregister($definition, true);
            } finally {
                DatabaseDump::restoreAllTables();
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    protected function generateGridUrl(array $routeParams = []): string
    {
        return $this->router->generate('admin_addresses_index', $routeParams);
    }

    /**
     * {@inheritDoc}
     */
    protected function getGridSelector(): string
    {
        return '#address_grid_table';
    }

    /**
     * {@inheritDoc}
     */
    protected function getFilterSearchButtonSelector(): string
    {
        return 'address[actions][search]';
    }

    /**
     * {@inheritDoc}
     */
    protected function parseEntityFromRow(Crawler $tr, int $i): TestEntityDTO
    {
        return new TestEntityDTO(
            (int) trim($tr->filter('.column-id_address')->text()),
            [
                'firstName' => trim($tr->filter('.column-lastname')->text()),
                'lastName' => trim($tr->filter('.column-address1')->text()),
                'address' => trim($tr->filter('.column-postcode')->text()),
                'postCode' => trim($tr->filter('.column-city')->text()),
                'city' => trim($tr->filter('.column-city')->text()),
                'country' => trim($tr->filter('.column-country_name')->text()),
            ]
        );
    }

    /**
     * {@inheritDoc}
     */
    protected function generateCreateUrl(): string
    {
        return $this->router->generate('admin_addresses_create');
    }

    /**
     * {@inheritDoc}
     */
    protected function getCreateSubmitButtonSelector(): string
    {
        return 'save-button';
    }

    /**
     * {@inheritDoc}
     */
    protected function getFormHandlerChecker(): FormHandlerChecker
    {
        /** @var FormHandlerChecker $checker */
        $checker = $this->client->getContainer()->get('prestashop.core.form.identifiable_object.handler.address_form_handler');

        return $checker;
    }

    /**
     * {@inheritDoc}
     */
    protected function generateEditUrl(array $routeParams): string
    {
        return $this->router->generate('admin_addresses_edit', $routeParams);
    }

    /**
     * {@inheritDoc}
     */
    protected function getEditSubmitButtonSelector(): string
    {
        return 'save-button';
    }
}

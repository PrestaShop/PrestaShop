<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Configure\ShopParameters;

use Configuration;
use Db;
use Module;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use Shop;
use ShopGroup;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Tests\Integration\Utility\LoginTrait;
use Tests\Resources\Resetter\CustomerGroupResetter;
use Tests\Resources\Resetter\ShopResetter;
use Tests\TestCase\SymfonyIntegrationTestCase;

class MultiShopCustomerGroupsControllerTest extends SymfonyIntegrationTestCase
{
    use LoginTrait;

    private const DEFAULT_LANGUAGE_ID = 1;
    private const DEFAULT_SHOP_ID = 1;
    private const DEFAULT_SHOP_GROUP_ID = 1;
    private const DEFAULT_CATEGORY_ID = 2;
    private const CUSTOMERS_GROUP_ID = 3;
    private const MISSING_SHOP_ID = 9999;
    private const SECOND_SHOP_NAME = 'Customer groups second shop';

    private const FORM_NAME = 'customer-groups-default-groups';
    private const SAVE_BUTTON = 'form-default-groups-options-save-button';

    private static int $firstShopOnlyGroupId;
    private static int $moduleGroupId;
    private static int $secondShopId;
    private static int $wholesaleGroupId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        ShopResetter::resetShops();
        CustomerGroupResetter::resetCustomerGroups();

        Configuration::updateGlobalValue(MultistoreConfig::FEATURE_STATUS, 1);
        $secondShop = new Shop();
        $secondShop->name = self::SECOND_SHOP_NAME;
        $secondShop->id_shop_group = (int) (new ShopGroup(self::DEFAULT_SHOP_GROUP_ID))->id;
        $secondShop->id_category = self::DEFAULT_CATEGORY_ID;
        $secondShop->save();
        self::$secondShopId = (int) $secondShop->id;

        /** @var CommandBusInterface $commandBus */
        $commandBus = self::bootKernel()->getContainer()->get('prestashop.core.command_bus');
        self::$wholesaleGroupId = self::addGroup($commandBus, 'Wholesale', [self::DEFAULT_SHOP_ID, self::$secondShopId]);
        self::$firstShopOnlyGroupId = self::addGroup($commandBus, 'First shop only', [self::DEFAULT_SHOP_ID]);
        self::$moduleGroupId = self::addGroup($commandBus, 'Module group', [self::DEFAULT_SHOP_ID]);
        self::ensureKernelShutdown();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        CustomerGroupResetter::resetCustomerGroups();
        ShopResetter::resetShops();
    }

    public function testDefaultGroupIsOverriddenThenInheritedAgainInShopContext(): void
    {
        $this->loginInSecondShopContext();

        $form = $this->getDefaultGroupsForm();
        $this->assertSame('PATCH', $form->get('_method')->getValue());
        $this->assertTrue($form->has(self::FORM_NAME . '[multistore_customers_group]'));

        $this->assertSaved($this->submitDefaultGroups($form, ['customers_group' => self::$wholesaleGroupId, 'multistore_customers_group' => '1']));
        $this->assertSame(self::$wholesaleGroupId, $this->getShopCustomersGroup());
        $this->assertSame(self::CUSTOMERS_GROUP_ID, (int) Configuration::getGlobalValue('PS_CUSTOMER_GROUP'));

        // The browser does not submit a field whose override checkbox is unchecked, nor the checkbox itself
        $this->assertSaved($this->submitDefaultGroups($this->getDefaultGroupsForm(), [], ['customers_group', 'multistore_customers_group']));
        $this->assertNull($this->getShopCustomersGroup());
    }

    public function testGroupOfAnotherShopCannotBeTheShopDefaultGroup(): void
    {
        $this->loginInSecondShopContext();

        $crawler = $this->submitDefaultGroups(
            $this->getDefaultGroupsForm(),
            ['customers_group' => self::$firstShopOnlyGroupId, 'multistore_customers_group' => '1']
        );

        $this->assertGreaterThan(0, $crawler->filter('.alert-danger .alert-text')->count());
        $this->assertCount(0, $crawler->filter('.alert-success .alert-text'));
        $this->assertNull($this->getShopCustomersGroup());
    }

    public function testDefaultGroupOfAnotherShopCannotBeDeletedFromTheGrid(): void
    {
        Configuration::updateValue('PS_CUSTOMER_GROUP', self::$wholesaleGroupId, false, self::DEFAULT_SHOP_GROUP_ID, self::$secondShopId);
        try {
            $this->client->disableReboot();
            $this->loginUser($this->client, ShopConstraint::shop(self::DEFAULT_SHOP_ID));
            $crawler = $this->client->request('GET', $this->client->getContainer()->get('router')->generate('admin_customer_groups_index'));
            $this->assertResponseIsSuccessful();

            $rows = $crawler->filter('#customer_groups_grid_table tbody tr')->reduce(
                fn (Crawler $row): bool => (int) trim($row->filter('.column-id_group')->text('0')) === self::$wholesaleGroupId
            );
            $this->assertCount(1, $rows);
            $this->assertCount(0, $rows->filter('.js-bulk-action-checkbox'), 'The default group of the second shop has a bulk checkbox in the first shop');
            $this->assertStringNotContainsString(
                $this->client->getContainer()->get('router')->generate('admin_customer_groups_delete', ['groupId' => self::$wholesaleGroupId]),
                $rows->html(),
                'The default group of the second shop has a delete action in the first shop'
            );
        } finally {
            Db::getInstance()->delete('configuration', sprintf('name = "PS_CUSTOMER_GROUP" AND id_shop = %d', self::$secondShopId));
            Configuration::resetStaticCache();
        }
    }

    public function testModuleSwitchedOffAlsoAppliesToTheShopAddedFromAllShops(): void
    {
        $this->client->disableReboot();
        $this->loginUser($this->client, ShopConstraint::allShops());
        $editUrl = $this->client->getContainer()->get('router')->generate('admin_customer_groups_edit', ['groupId' => self::$moduleGroupId]);
        $crawler = $this->client->request('GET', $editUrl);
        $this->assertResponseIsSuccessful();
        $bankwireId = (int) Module::getModuleIdByName('bankwire');

        $data = $crawler->selectButton('save-button')->form()->getPhpValues();
        $this->assertContains((string) $bankwireId, $data['customer_group']['authorized_modules']);
        $data['customer_group']['authorized_modules'] = array_values(array_diff($data['customer_group']['authorized_modules'], [(string) $bankwireId]));
        $data['customer_group']['shop_association'] = [(string) self::DEFAULT_SHOP_ID, (string) self::$secondShopId];
        $this->client->request('POST', $editUrl, $data);
        $this->assertResponseRedirects();

        /** @var GroupRepository $groupRepository */
        $groupRepository = $this->client->getContainer()->get(GroupRepository::class);
        foreach ([self::DEFAULT_SHOP_ID, self::$secondShopId] as $shopId) {
            $moduleIds = $groupRepository->getAuthorizedModuleIds(self::$moduleGroupId, [$shopId]);
            $this->assertNotEmpty($moduleIds);
            $this->assertNotContains($bankwireId, $moduleIds, sprintf('bankwire is still authorized on shop %d', $shopId));
        }
    }

    public function testSavingWithoutAnyShopIsRefused(): void
    {
        $editUrl = $this->loginAndGetEditUrl(ShopConstraint::allShops(), self::$firstShopOnlyGroupId);
        $data = $this->getFormValues($editUrl);
        unset($data['customer_group']['shop_association']);
        $crawler = $this->client->request('POST', $editUrl, $data);

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('"Store association" field is required', $crawler->filter('form[name="customer_group"]')->text());
        $this->assertSame([self::DEFAULT_SHOP_ID], $this->getGroupRepository()->getAssociatedShopIds(self::$firstShopOnlyGroupId));
    }

    public function testSavingWithAMissingShopShowsAnError(): void
    {
        $editUrl = $this->loginAndGetEditUrl(ShopConstraint::allShops(), self::$firstShopOnlyGroupId);
        $createUrl = $this->client->getContainer()->get('router')->generate('admin_customer_groups_create');

        foreach ([$editUrl, $createUrl] as $url) {
            $data = $this->getFormValues($url);
            $data['customer_group']['name'][self::DEFAULT_LANGUAGE_ID] = 'Missing shop';
            $data['customer_group']['shop_association'] = [(string) self::DEFAULT_SHOP_ID, (string) self::MISSING_SHOP_ID];
            $crawler = $this->client->request('POST', $url, $data);

            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString('cannot be loaded (or found)', $crawler->filter('.alert-danger')->text());
            $this->assertSame('Missing shop', $crawler->filter(sprintf('[name="customer_group[name][%d]"]', self::DEFAULT_LANGUAGE_ID))->attr('value'));
        }
        $this->assertSame([self::DEFAULT_SHOP_ID], $this->getGroupRepository()->getAssociatedShopIds(self::$firstShopOnlyGroupId));
    }

    public function testModulesAreDisabledWhenTheGroupHasNoShopInTheContext(): void
    {
        $editUrl = $this->loginAndGetEditUrl(ShopConstraint::shop(self::$secondShopId), self::$firstShopOnlyGroupId);
        $crawler = $this->client->request('GET', $editUrl);
        $this->assertResponseIsSuccessful();
        $modules = $crawler->filter('input[name="customer_group[authorized_modules][]"]');
        $this->assertGreaterThan(0, $modules->count());
        $this->assertCount($modules->count(), $modules->filter('[disabled]'));
        $this->assertStringContainsString('not associated with any store of the current context', $crawler->filter('form[name="customer_group"]')->text());

        // Disabled in the page, so a submitted list is ignored
        $initialModuleIds = $this->getGroupRepository()->getAuthorizedModuleIds(self::$firstShopOnlyGroupId, [self::DEFAULT_SHOP_ID]);
        $data = $this->getFormValues($editUrl);
        $data['customer_group']['authorized_modules'] = [(string) Module::getModuleIdByName('bankwire')];
        $this->client->request('POST', $editUrl, $data);
        $this->assertResponseRedirects();
        $this->assertSame($initialModuleIds, $this->getGroupRepository()->getAuthorizedModuleIds(self::$firstShopOnlyGroupId, [self::DEFAULT_SHOP_ID]));
    }

    private function loginAndGetEditUrl(ShopConstraint $shopConstraint, int $groupId): string
    {
        $this->client->disableReboot();
        $this->loginUser($this->client, $shopConstraint);

        return $this->client->getContainer()->get('router')->generate('admin_customer_groups_edit', ['groupId' => $groupId]);
    }

    private function getFormValues(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $crawler->selectButton('save-button')->form()->getPhpValues();
    }

    private function getGroupRepository(): GroupRepository
    {
        return $this->client->getContainer()->get(GroupRepository::class);
    }

    private static function addGroup(CommandBusInterface $commandBus, string $name, array $shopIds): int
    {
        /** @var GroupId $groupId */
        $groupId = $commandBus->handle(new AddCustomerGroupCommand(
            [self::DEFAULT_LANGUAGE_ID => $name],
            new DecimalNumber('0'),
            false,
            true,
            $shopIds
        ));

        return $groupId->getValue();
    }

    private function loginInSecondShopContext(): void
    {
        $this->client->disableReboot();
        $this->loginUser($this->client, ShopConstraint::shop(self::$secondShopId));
        Shop::resetStaticCache();
        Shop::resetContext();
    }

    private function getDefaultGroupsForm(): Form
    {
        $crawler = $this->client->request('GET', $this->client->getContainer()->get('router')->generate('admin_customer_groups_index'));
        $this->assertResponseIsSuccessful();

        return $crawler->selectButton(self::SAVE_BUTTON)->form();
    }

    /**
     * Sends what the browser sends once the JS enabled the overridden fields: the test client cannot run it.
     */
    private function submitDefaultGroups(Form $form, array $values, array $removedFields = []): Crawler
    {
        $data = $form->getPhpValues();
        $data[self::FORM_NAME] = array_merge($data[self::FORM_NAME] ?? [], $values);
        foreach ($removedFields as $removedField) {
            unset($data[self::FORM_NAME][$removedField]);
        }

        // The form is rendered as POST with a _method override, which the browser request is routed as
        $this->client->request($data['_method'], $form->getUri(), $data);

        return $this->client->followRedirect();
    }

    private function assertSaved(Crawler $crawler): void
    {
        $this->assertCount(0, $crawler->filter('.alert-danger .alert-text'), $crawler->filter('.alert-danger')->text(''));
        $this->assertCount(1, $crawler->filter('.alert-success .alert-text'));
    }

    private function getShopCustomersGroup(): ?int
    {
        $value = Db::getInstance()->getValue(sprintf(
            'SELECT value FROM `%sconfiguration` WHERE name = "PS_CUSTOMER_GROUP" AND id_shop = %d',
            _DB_PREFIX_,
            self::$secondShopId
        ));

        return false === $value ? null : (int) $value;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Configure\AdvancedParameters;

use Configuration;
use Context;
use Employee;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Command\UpdateProfilePermissionsCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfilePermissions;
use PrestaShop\PrestaShop\Core\FeatureFlag\FeatureFlagManager;
use Shop;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Tab;
use Tests\Integration\Utility\LoginTrait;
use Tests\Resources\DatabaseDump;

class PermissionControllerTest extends WebTestCase
{
    use LoginTrait;

    private const SUPER_ADMIN_PROFILE_ID = 1;
    private const TRANSLATOR_PROFILE_ID = 3;
    private const SALESMAN_PROFILE_ID = 4;
    private const SALESMAN_EMAIL = 'salesman@prestashop.com';

    private static ?Employee $initialEmployee;

    private KernelBrowser $client;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$initialEmployee = Context::getContext()->employee;
        self::restoreTables();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreTables();
        // The limited employee must not stay in the legacy context of the next tests
        Context::getContext()->employee = self::$initialEmployee;
        Shop::resetStaticCache();
        parent::tearDownAfterClass();
    }

    private static function restoreTables(): void
    {
        DatabaseDump::restoreTables(['access', 'module_access', 'authorization_role', 'feature_flag', 'employee', 'employee_shop', 'employee_session', 'admin_filter', 'configuration', 'shop']);
        Configuration::resetStaticCache();
        Shop::resetStaticCache();
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::restoreTables();
        $this->client = self::createClient();
        $this->client->getContainer()->get(FeatureFlagManager::class)->enable('permission');
    }

    public function testListTheProfiles(): void
    {
        self::loginUser($this->client);
        $crawler = $this->client->request('GET', $this->generateUrl('admin_permissions_index'));

        $this->assertResponseIsSuccessful();
        $grid = $crawler->filter('#profile_permission_grid_table');
        foreach (['SuperAdmin', 'Logistician', 'Translator', 'Salesman'] as $name) {
            $this->assertStringContainsString($name, $grid->text());
        }
        $this->assertCount(4, $grid->filter('a.grid-edit-row-link'));
        $this->assertCount(0, $grid->filter('.grid-delete-row-link'));
    }

    public function testMultistoreInfoIsDisplayedWhenMultistoreIsUsed(): void
    {
        $message = 'this page is available in all shops context only';
        self::loginUser($this->client);
        $crawler = $this->requestEditPage(self::TRANSLATOR_PROFILE_ID);
        $this->assertStringNotContainsString($message, $crawler->text());

        $this->addSecondShop();
        foreach ([
            $this->generateUrl('admin_permissions_index'),
            $this->generateUrl('admin_permissions_edit', ['profileId' => self::TRANSLATOR_PROFILE_ID]),
        ] as $url) {
            $crawler = $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString($message, $crawler->text());
        }
    }

    public function testUpdatePermissions(): void
    {
        self::loginUser($this->client);
        $ordersTabId = $this->getTabId('AdminOrders');

        $crawler = $this->requestEditPage(self::TRANSLATOR_PROFILE_ID);
        $this->assertFalse($this->isChecked($crawler, $ordersTabId, 'read'));
        // The checkboxes have no name: only one field by table is submitted, plus the token
        $this->assertCount(3, $crawler->filter('.js-permissions-form')->form()->all());

        $this->submit($crawler, [['tabId' => $ordersTabId, 'read' => true, 'create' => false, 'update' => true, 'delete' => false]]);
        $this->assertResponseRedirects($this->generateUrl('admin_permissions_index'));

        $crawler = $this->requestEditPage(self::TRANSLATOR_PROFILE_ID);
        $this->assertTrue($this->isChecked($crawler, $ordersTabId, 'read'));
        $this->assertFalse($this->isChecked($crawler, $ordersTabId, 'create'));
        $this->assertTrue($this->isChecked($crawler, $ordersTabId, 'update'));
        $this->assertFalse($this->isChecked($crawler, $ordersTabId, 'delete'));
    }

    public function testInvalidJsonIsRefused(): void
    {
        self::loginUser($this->client);
        $form = $this->requestEditPage(self::TRANSLATOR_PROFILE_ID)->filter('.js-permissions-form')->form();
        $form['profile_permissions[tab_permissions]'] = '{"not": "a list"}';
        $crawler = $this->client->submit($form);

        $this->assertResponseIsSuccessful();
        $this->assertGreaterThan(0, $crawler->filter('.alert-danger')->count());
    }

    public function testSuperAdminPermissionsAreNotEditable(): void
    {
        self::loginUser($this->client);
        $crawler = $this->requestEditPage(self::SUPER_ADMIN_PROFILE_ID);

        $this->assertStringContainsString('Administrator permissions cannot be modified.', $crawler->text());
        $this->assertCount(0, $crawler->filter('.js-permissions-form'));
    }

    public function testUnknownProfileRedirectsToTheList(): void
    {
        self::loginUser($this->client);
        $this->client->request('GET', $this->generateUrl('admin_permissions_edit', ['profileId' => 987654]));

        $this->assertResponseRedirects($this->generateUrl('admin_permissions_index'));
    }

    public function testEmployeeWithoutTheUpdateRightCannotOpenTheForm(): void
    {
        $this->grantPermissionsAccess(['read' => true, 'update' => false]);
        $this->loginSalesman();

        $this->client->request('GET', $this->generateUrl('admin_permissions_index'));
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', $this->generateUrl('admin_permissions_edit', ['profileId' => self::TRANSLATOR_PROFILE_ID]));
        $this->assertResponseRedirects();
    }

    public function testEmployeeCannotChangePermissionsTheyDoNotHave(): void
    {
        $this->grantPermissionsAccess(['read' => true, 'update' => true]);
        $this->loginSalesman();
        $ordersTabId = $this->getTabId('AdminOrders');
        $translationsTabId = $this->getTabId('AdminTranslations');

        $crawler = $this->requestEditPage(self::TRANSLATOR_PROFILE_ID);
        $this->assertNull($this->getCheckbox($crawler, $ordersTabId, 'read')->attr('disabled'));
        $this->assertNotNull($this->getCheckbox($crawler, $translationsTabId, 'read')->attr('disabled'));

        // Forged submission, the checkbox is disabled in the page
        $this->submit($crawler, [['tabId' => $translationsTabId, 'read' => false, 'create' => false, 'update' => false, 'delete' => false]]);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('You cannot change permissions that you do not have yourself.', (string) $this->client->getResponse()->getContent());
        $this->assertTrue($this->hasReadPermission(self::TRANSLATOR_PROFILE_ID, 'AdminTranslations'));

        $this->submit($this->requestEditPage(self::TRANSLATOR_PROFILE_ID), [['tabId' => $ordersTabId, 'read' => true, 'create' => false, 'update' => false, 'delete' => false]]);
        $this->assertResponseRedirects();
        $this->assertTrue($this->hasReadPermission(self::TRANSLATOR_PROFILE_ID, 'AdminOrders'));
    }

    private function requestEditPage(int $profileId): Crawler
    {
        // Keeps the CSRF token of the page for the submission
        $this->client->disableReboot();
        $crawler = $this->client->request('GET', $this->generateUrl('admin_permissions_edit', ['profileId' => $profileId]));
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    private function submit(Crawler $crawler, array $tabPermissions): void
    {
        $form = $crawler->filter('.js-permissions-form')->form();
        $form['profile_permissions[tab_permissions]'] = json_encode($tabPermissions, JSON_THROW_ON_ERROR);
        $this->client->submit($form);
    }

    private function getCheckbox(Crawler $crawler, int $tabId, string $permission): Crawler
    {
        $checkbox = $crawler->filter(sprintf('#profile_permissions_tab_permissions_table tr[data-row-id="%d"] .js-permission-checkbox[data-permission="%s"]', $tabId, $permission));
        $this->assertCount(1, $checkbox);

        return $checkbox;
    }

    private function isChecked(Crawler $crawler, int $tabId, string $permission): bool
    {
        return null !== $this->getCheckbox($crawler, $tabId, $permission)->attr('checked');
    }

    private function grantPermissionsAccess(array $permissions): void
    {
        $this->client->getContainer()->get('prestashop.core.command_bus')->handle(
            (new UpdateProfilePermissionsCommand(self::SALESMAN_PROFILE_ID))->setTabPermissions([
                $permissions + ['tabId' => $this->getTabId('AdminAccess'), 'create' => false, 'delete' => false],
            ])
        );
    }

    private function loginSalesman(): void
    {
        $employee = new Employee();
        $employee->firstname = 'Sales';
        $employee->lastname = 'Man';
        $employee->email = self::SALESMAN_EMAIL;
        $employee->passwd = password_hash('not_used', PASSWORD_BCRYPT);
        $employee->id_lang = 1;
        $employee->id_profile = self::SALESMAN_PROFILE_ID;
        $employee->default_tab = $this->getTabId('AdminOrders');
        $employee->active = true;
        $employee->add();
        $employee->associateTo([1]);

        // The previous command already built the employee context of this kernel, without any employee
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        self::loginUser($this->client, null, self::SALESMAN_EMAIL);
    }

    private function hasReadPermission(int $profileId, string $className): bool
    {
        /** @var CommandBusInterface $queryBus */
        $queryBus = $this->client->getContainer()->get('prestashop.core.query_bus');
        /** @var ProfilePermissions $permissions */
        $permissions = $queryBus->handle(new GetProfilePermissions($profileId));
        foreach ($permissions->getTabPermissions() as $tab) {
            if ($tab->getClassName() === $className) {
                return $tab->getRead();
            }
        }
        $this->fail(sprintf('Tab %s not found', $className));
    }

    private function addSecondShop(): void
    {
        Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 1);
        $shop = new Shop();
        $shop->name = 'Second shop';
        $shop->id_shop_group = 1;
        $shop->id_category = 2;
        $shop->theme_name = 'hummingbird';
        $shop->active = true;
        $shop->add();
        Shop::resetStaticCache();
    }

    private function getTabId(string $className): int
    {
        return (int) Tab::getIdFromClassName($className);
    }

    private function generateUrl(string $route, array $parameters = []): string
    {
        return $this->client->getContainer()->get('router')->generate($route, $parameters);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Improve\Modules;

use Configuration;
use Employee;
use PrestaShop\PrestaShop\Core\Module\ModuleCollection;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;
use Profile;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Routing\Router;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\Utility\LoginTrait;
use Tests\Integration\Utility\PageVoter;
use Tools;

class AlertsControllerTest extends WebTestCase
{
    use LoginTrait;

    private const RESTRICTED_EMPLOYEE_EMAIL = 'alerts-restricted@prestashop.com';

    private KernelBrowser $client;
    private Router $router;
    private ?Employee $restrictedEmployee = null;
    private ?Profile $restrictedProfile = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();
        $this->router = self::$kernel->getContainer()->get('router');

        $moduleRepository = $this->createMock(ModuleRepository::class);
        $moduleRepository->method('getMustBeConfiguredModules')->willReturn(new ModuleCollection());
        $moduleRepository->method('getUpgradableModules')->willReturn(new ModuleCollection());
        self::$kernel->getContainer()->set(ModuleRepository::class, $moduleRepository);

        PageVoter::checkProfilePermissions(true);
    }

    protected function tearDown(): void
    {
        PageVoter::checkProfilePermissions(false);
        if (null !== $this->restrictedEmployee) {
            $this->restrictedEmployee->delete();
        }
        if (null !== $this->restrictedProfile) {
            $this->restrictedProfile->delete();
        }

        parent::tearDown();
    }

    public function testNotificationsCountIsReturnedToAnEmployeeAllowedToSeeModuleNotifications(): void
    {
        $this->loginUser($this->client);

        $this->client->request('GET', $this->router->generate('admin_module_notification_count'));

        $response = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertEquals(
            ['to_update' => 0, 'to_configure' => 0, 'count' => 0],
            json_decode((string) $response->getContent(), true)
        );
    }

    public function testNotificationsCountIsDeniedToAnEmployeeWithoutAccessToModuleNotifications(): void
    {
        $this->createRestrictedEmployee();
        $this->loginUser($this->client, null, self::RESTRICTED_EMPLOYEE_EMAIL);

        $this->client->request('GET', $this->router->generate('admin_module_notification_count'));

        $this->assertEquals(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    /**
     * Creates an employee whose profile has no permission at all.
     */
    private function createRestrictedEmployee(): void
    {
        $defaultLanguageId = (int) Configuration::get('PS_LANG_DEFAULT');

        $this->restrictedProfile = new Profile();
        $this->restrictedProfile->name = [$defaultLanguageId => 'Alerts restricted'];
        $this->restrictedProfile->add();

        $this->restrictedEmployee = new Employee();
        $this->restrictedEmployee->firstname = 'Alerts';
        $this->restrictedEmployee->lastname = 'Restricted';
        $this->restrictedEmployee->email = self::RESTRICTED_EMPLOYEE_EMAIL;
        $this->restrictedEmployee->passwd = Tools::hash(Tools::passwdGen(16));
        $this->restrictedEmployee->id_lang = $defaultLanguageId;
        $this->restrictedEmployee->id_profile = (int) $this->restrictedProfile->id;
        $this->restrictedEmployee->active = true;
        $this->restrictedEmployee->add();
    }
}

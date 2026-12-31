<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Controller\Admin\Improve;

use Context;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Module\ModuleCollection;
use PrestaShop\PrestaShop\Core\Module\ModuleInterface;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Routing\Router;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Translation\Translator;
use Tests\Integration\Utility\LoginTrait;

class ModuleControllerTest extends WebTestCase
{
    use LoginTrait;

    /**
     * @var KernelBrowser
     */
    protected $client;
    /**
     * @var Router
     */
    protected $router;
    /**
     * @var Translator
     */
    protected $translator;
    /**
     * @var LegacyContext
     */
    protected $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();
        $this->loginUser($this->client);
        $this->router = self::$kernel->getContainer()->get('router');
        $this->context = self::$kernel->getContainer()->get('prestashop.adapter.legacy.context');

        Context::setInstanceForTesting($this->context->getContext());

        // Mock the configuration so that unknown keys fall back to the provided default instead of
        // throwing, allowing the full admin request lifecycle - which reads many configuration
        // entries - to run without having to list every single one here.
        $configurationValues = [
            '_PS_MODE_DEMO_' => true,
            '_PS_ROOT_DIR_' => _PS_ROOT_DIR_,
            '_PS_MODULE_DIR_' => _PS_ROOT_DIR_ . '/tests/Resources/modules/',
            '_PS_ALL_THEMES_DIR_' => dirname(__DIR__, 6) . '/themes/',
            'PS_SHOP_DEFAULT' => '1',
            'PS_COOKIE_CHECKIP' => '1',
            'PS_LANG_DEFAULT' => '1',
            'PS_SSL_ENABLED' => '0',
            'PS_CURRENCY_DEFAULT' => '1',
            'PS_COUNTRY_DEFAULT' => '1',
        ];
        $configurationMock = $this->createMock(Configuration::class);
        $configurationMock
            ->method('get')
            ->willReturnCallback(static function ($name, $default = null) use ($configurationValues) {
                return $configurationValues[$name] ?? $default;
            });

        self::$kernel->getContainer()->set('prestashop.adapter.legacy.configuration', $configurationMock);
        self::$kernel->getContainer()->set(ConfigurationInterface::class, $configurationMock);
        self::$kernel->getContainer()->set(Configuration::class, $configurationMock);

        $instancelessModule = $this->createMock(ModuleInterface::class);
        $instancelessModule->method('getInstance')->willReturn(null);

        $moduleRepository = $this->createMock(ModuleRepository::class);
        $moduleRepository->method('getList')->willReturn(new ModuleCollection());
        $moduleRepository->method('getModule')->willReturn($instancelessModule);
        self::$kernel->getContainer()->set(ModuleRepository::class, $moduleRepository);
    }

    public function testModuleAction(): void
    {
        $moduleName = 'test-module';

        $installModuleRoute = $this->router->generate('admin_module_manage_action', [
            'action' => 'install',
            'module_name' => $moduleName,
        ]);
        $this->client->request('POST', $installModuleRoute);

        $response = $this->client->getResponse();
        $responseContent = $response->getContent();

        $decodedContent = json_decode($responseContent, true);

        $this->assertArrayHasKey($moduleName, $decodedContent);

        $this->assertArrayHasKey('status', $decodedContent[$moduleName]);
        $this->assertFalse($decodedContent[$moduleName]['status']);

        $this->assertArrayHasKey('msg', $decodedContent[$moduleName]);

        $this->assertEquals('This functionality has been disabled.', $decodedContent[$moduleName]['msg']);
    }

    public function testImportModuleAction(): void
    {
        $importModuleRoute = $this->router->generate('admin_module_import');
        $this->client->request('POST', $importModuleRoute);

        $response = $this->client->getResponse();
        $responseContent = $response->getContent();

        $decodedContent = json_decode($responseContent, true);

        $this->assertArrayHasKey('msg', $decodedContent);
        $this->assertEquals('This functionality has been disabled.', $decodedContent['msg']);
    }

    /**
     * @dataProvider getMissingModuleNames
     */
    public function testConfigureMissingModuleRedirectsToModuleManager(string $moduleName): void
    {
        $this->client->request('GET', $this->router->generate('admin_module_configure_action', [
            'module_name' => $moduleName,
        ]));

        $response = $this->client->getResponse();
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            parse_url($this->router->generate('admin_module_manage'), PHP_URL_PATH),
            parse_url((string) $response->headers->get('Location'), PHP_URL_PATH)
        );
        $session = $this->client->getRequest()->getSession();
        $this->assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $this->assertSame(
            [sprintf('The module "%s" cannot be found', $moduleName)],
            $session->getFlashBag()->peek('error')
        );
    }

    public static function getMissingModuleNames(): iterable
    {
        yield 'unknown module' => ['unknown_module'];
        // Without a token in the URL, a parameter concatenated to the link ends up in the module name
        yield 'parameter glued to the module name' => ['psgdpr&page=dataConsent'];
    }
}

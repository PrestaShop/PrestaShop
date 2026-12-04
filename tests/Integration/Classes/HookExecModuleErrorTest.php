<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Cache;
use Db;
use Hook;
use HookCore;
use Module;
use PrestaShop\PrestaShop\Adapter\Environment;
use PrestaShop\PrestaShop\Adapter\ServiceLocator;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Foundation\IoC\Container;
use PrestaShopLogger;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;
use TypeError;

class HookExecModuleErrorTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['hook', 'hook_module', 'log'];
    private const HOOK_NAME = 'actionHookExecModuleErrorTest';
    private const MODULE_NAME = 'ps_banner';

    private ?Container $initialServiceContainer;

    /** @var array<string, Module> */
    private array $initialModuleInstances;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        self::bootKernel();

        Module::getInstanceByName(self::MODULE_NAME)->registerHook(self::HOOK_NAME, [1]);
        Cache::clean('*');
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Cache::clean('*');
    }

    protected function setUp(): void
    {
        parent::setUp();
        PrestaShopLogger::eraseAllLogs();
        // Each test runs as a new request
        (new ReflectionProperty(HookCore::class, 'loggedModuleErrors'))->setValue(null, []);
        $this->initialServiceContainer = ServiceLocator::getContainer();

        $moduleInstances = new ReflectionProperty(Module::class, '_INSTANCE');
        $this->initialModuleInstances = $moduleInstances->getValue();
        $moduleInstances->setValue(null, [self::MODULE_NAME => $this->createFailingModule()] + $this->initialModuleInstances);
    }

    protected function tearDown(): void
    {
        ServiceLocator::setServiceContainerInstance($this->initialServiceContainer);
        (new ReflectionProperty(Module::class, '_INSTANCE'))->setValue(null, $this->initialModuleInstances);
        parent::tearDown();
    }

    public function testModuleErrorDoesNotBreakTheHookAndIsLoggedOncePerRequestWithoutDebug(): void
    {
        $this->setDebugMode(false);

        self::assertSame('', Hook::exec(self::HOOK_NAME));
        self::assertSame('', Hook::exec(self::HOOK_NAME));

        $logs = Db::getInstance()->executeS(
            'SELECT message, severity, object_type FROM ' . _DB_PREFIX_ . 'log WHERE message LIKE "Hook ' . self::HOOK_NAME . ' of module ' . self::MODULE_NAME . ' failed: TypeError: Simulated module error%"'
        );
        self::assertCount(1, $logs);
        self::assertSame(PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR, (int) $logs[0]['severity']);
        self::assertSame('Module', $logs[0]['object_type']);
    }

    public function testModuleErrorIsThrownInDebugMode(): void
    {
        $this->setDebugMode(true);

        try {
            Hook::exec(self::HOOK_NAME);
            self::fail('Hook::exec() should have thrown in debug mode.');
        } catch (CoreException $exception) {
            self::assertInstanceOf(TypeError::class, $exception->getPrevious());
        }
    }

    private function setDebugMode(bool $isDebug): void
    {
        $container = new Container();
        $container->bind('\\PrestaShop\\PrestaShop\\Adapter\\Environment', new Environment($isDebug));
        ServiceLocator::setServiceContainerInstance($container);
    }

    private function createFailingModule(): Module
    {
        return new class(self::MODULE_NAME) extends Module {
            public function __construct(string $name)
            {
                $this->name = $name;
                parent::__construct($name);
            }

            public function hookActionHookExecModuleErrorTest(): void
            {
                throw new TypeError('Simulated module error');
            }
        };
    }
}

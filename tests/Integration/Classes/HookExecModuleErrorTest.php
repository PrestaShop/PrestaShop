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
use Module;
use PrestaShop\PrestaShop\Adapter\Environment;
use PrestaShop\PrestaShop\Adapter\ServiceLocator;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Foundation\IoC\Container;
use PrestaShop\PrestaShop\Core\Module\WidgetInterface;
use PrestaShopLogger;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;
use TypeError;

class HookExecModuleErrorTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['hook', 'hook_module', 'log'];
    private const HOOK_NAME = 'actionHookExecModuleErrorTest';
    private const LOGGER_HOOK_NAME = 'actionObjectPrestaShopLoggerAddBefore';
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

    public function testModuleErrorDoesNotBreakTheHookAndIsLoggedOnceWithoutDebug(): void
    {
        $this->setDebugMode(false);

        self::assertSame('', $this->execHook());
        self::assertSame('', $this->execHook());
        // Another request: the logger per-request cache is empty
        (new ReflectionProperty(PrestaShopLogger::class, 'is_present'))->setValue(null, []);
        self::assertSame('', $this->execHook());

        $logs = $this->getLogs('Hook ' . self::HOOK_NAME . ' of module ' . self::MODULE_NAME . ' failed: TypeError: Simulated module error');
        self::assertCount(1, $logs);
        self::assertSame(PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR, (int) $logs[0]['severity']);
        self::assertSame('Module', $logs[0]['object_type']);
    }

    public function testModuleFailingWhileTheErrorIsLoggedDoesNotLoop(): void
    {
        $this->setDebugMode(false);
        // Writing the log runs this hook, where the module fails again
        Module::getInstanceByName(self::MODULE_NAME)->registerHook(self::LOGGER_HOOK_NAME, [1]);
        Cache::clean('*');

        self::assertSame('', $this->execHook());

        self::assertCount(1, $this->getLogs('Hook ' . self::HOOK_NAME . ' of module ' . self::MODULE_NAME . ' failed'));
        self::assertCount(0, $this->getLogs('Hook ' . self::LOGGER_HOOK_NAME . ' of module'));
    }

    public function testWidgetErrorWithoutHookDoesNotBreakTheRenderingWithoutDebug(): void
    {
        $this->setDebugMode(false);

        // {widget name="..."} without hook= renders with a null hook name
        self::assertSame('', Hook::coreRenderWidget(Module::getInstanceByName(self::MODULE_NAME), null, []));

        self::assertCount(1, $this->getLogs('Widget of module ' . self::MODULE_NAME . ' failed: TypeError: Simulated widget error'));
    }

    public function testModuleErrorIsThrownInDebugMode(): void
    {
        $this->setDebugMode(true);

        // CoreException wraps the module error and keeps its message
        $this->expectException(CoreException::class);
        $this->expectExceptionMessage('Simulated module error');

        Hook::exec(self::HOOK_NAME);
    }

    /**
     * @phpstan-impure
     */
    private function execHook(): mixed
    {
        return Hook::exec(self::HOOK_NAME);
    }

    private function setDebugMode(bool $isDebug): void
    {
        $container = new Container();
        $container->bind('\\PrestaShop\\PrestaShop\\Adapter\\Environment', new Environment($isDebug));
        ServiceLocator::setServiceContainerInstance($container);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function getLogs(string $messagePrefix): array
    {
        return Db::getInstance()->executeS(
            'SELECT message, severity, object_type FROM ' . _DB_PREFIX_ . 'log WHERE message LIKE \'' . pSQL($messagePrefix) . '%\''
        );
    }

    private function createFailingModule(): Module
    {
        return new class(self::MODULE_NAME) extends Module implements WidgetInterface {
            public function __construct(string $name)
            {
                $this->name = $name;
                parent::__construct($name);
            }

            public function hookActionHookExecModuleErrorTest(): void
            {
                throw new TypeError('Simulated module error');
            }

            public function hookActionObjectPrestaShopLoggerAddBefore(): void
            {
                throw new TypeError('Simulated module error while logging');
            }

            public function renderWidget($hookName, array $configuration)
            {
                throw new TypeError('Simulated widget error');
            }

            public function getWidgetVariables($hookName, array $configuration)
            {
                return [];
            }
        };
    }
}

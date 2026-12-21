<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Cache;
use Closure;
use Configuration;
use Module;
use Order;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class OrderIsReturnableHookTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['configuration', 'hook', 'hook_module'];
    private const HOOK_NAME = 'actionOrderIsReturnable';
    private const MODULE_NAME = 'ps_banner';
    private const ORDER_ID = 1;

    /** @var array<string, Module> */
    private array $initialModuleInstances;

    /** @var array<int, array{order: Order, is_returnable: bool}> */
    private array $calls = [];

    private ?bool $forcedResult = null;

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
        Configuration::resetStaticCache();
        Cache::clean('*');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->calls = [];
        $this->forcedResult = null;
        $moduleInstances = new ReflectionProperty(Module::class, '_INSTANCE');
        $this->initialModuleInstances = $moduleInstances->getValue();
        $moduleInstances->setValue(null, [self::MODULE_NAME => $this->createModule()] + $this->initialModuleInstances);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Module::class, '_INSTANCE'))->setValue(null, $this->initialModuleInstances);
        parent::tearDown();
    }

    public function testHookIsNotCalledWhenMerchandiseReturnsAreDisabled(): void
    {
        Configuration::updateValue('PS_ORDER_RETURN', 0);
        $this->forcedResult = true;

        self::assertFalse($this->getOrder()->isReturnable());
        self::assertSame([], $this->calls);
    }

    public function testHookReceivesTheOrderAndTheNativeResult(): void
    {
        Configuration::updateValue('PS_ORDER_RETURN', 1);
        $order = $this->getOrder();
        $nativeResult = $order->isPaidAndShipped() && $order->getNumberOfDays();

        self::assertSame($nativeResult, $order->isReturnable());
        self::assertCount(1, $this->calls);
        self::assertSame((int) $order->id, (int) $this->calls[0]['order']->id);
        self::assertSame($nativeResult, $this->calls[0]['is_returnable']);
    }

    /**
     * @dataProvider getForcedResults
     */
    public function testModuleCanChangeTheResult(bool $forcedResult): void
    {
        Configuration::updateValue('PS_ORDER_RETURN', 1);
        $this->forcedResult = $forcedResult;

        self::assertSame($forcedResult, $this->getOrder()->isReturnable());
    }

    public static function getForcedResults(): iterable
    {
        yield 'returnable' => [true];
        yield 'not returnable' => [false];
    }

    private function getOrder(): Order
    {
        $order = new Order(self::ORDER_ID);
        self::assertSame(self::ORDER_ID, (int) $order->id, 'The order fixture is missing.');

        return $order;
    }

    private function createModule(): Module
    {
        $handler = function (array $params): void {
            $this->calls[] = ['order' => $params['order'], 'is_returnable' => $params['is_returnable']];
            if ($this->forcedResult !== null) {
                // is_returnable is passed by reference
                $params['is_returnable'] = $this->forcedResult;
            }
        };

        return new class(self::MODULE_NAME, $handler) extends Module {
            private Closure $handler;

            public function __construct(string $name, Closure $handler)
            {
                $this->name = $name;
                $this->handler = $handler;
                parent::__construct($name);
            }

            /**
             * @param array{order: Order, is_returnable: bool} $params
             */
            public function hookActionOrderIsReturnable(array $params): void
            {
                ($this->handler)($params);
            }
        };
    }
}

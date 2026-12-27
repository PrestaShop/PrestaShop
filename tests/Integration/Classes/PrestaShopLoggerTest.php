<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Db;
use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShopLogger;
use ReflectionProperty;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class PrestaShopLoggerTest extends KernelTestCase
{
    private const MESSAGE = 'PrestaShopLoggerTest duplicate check';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootKernel();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        DatabaseDump::restoreTables(['log']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        PrestaShopLogger::eraseAllLogs();
    }

    protected function tearDown(): void
    {
        Shop::setContext(Shop::CONTEXT_SHOP, 1);
        parent::tearDown();
    }

    #[DataProvider('provideShopContexts')]
    public function testIdenticalLogIsWrittenOnce(int $shopContext, ?int $shopContextId): void
    {
        Shop::setContext($shopContext, $shopContextId);

        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR));
        self::assertFalse(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR));
        // Another request: only the database can tell the log is already there
        $this->clearRequestCache();
        self::assertFalse(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR));

        self::assertSame(1, $this->countLogs());
    }

    /**
     * @return iterable<string, array{int, int|null}>
     */
    public static function provideShopContexts(): iterable
    {
        // A shop context stores a NULL shop group, an all shops context a NULL shop and shop group
        yield 'shop' => [Shop::CONTEXT_SHOP, 1];
        yield 'all shops' => [Shop::CONTEXT_ALL, null];
    }

    public function testIdenticalLogFromAPreviousDayDoesNotPreventTodaysLog(): void
    {
        PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR);
        Db::getInstance()->execute(
            'UPDATE ' . _DB_PREFIX_ . 'log SET date_add = "' . date('Y-m-d H:i:s', strtotime('yesterday 23:59:59')) . '" WHERE message = "' . pSQL(self::MESSAGE) . '"'
        );
        $this->clearRequestCache();

        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR));
        self::assertSame(2, $this->countLogs());
    }

    public function testLogsWithFieldsGivingTheSameConcatenationAreBothWritten(): void
    {
        // Both concatenate to "<message>330"
        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE . '3', PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR, 0));
        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR, 30));
    }

    public function testDuplicateIsWrittenWhenAllowed(): void
    {
        PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR);
        $this->clearRequestCache();

        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR, null, null, null, true));
        self::assertSame(2, $this->countLogs());
    }

    public function testLogIsWrittenAgainAfterErasingLogs(): void
    {
        PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR);
        PrestaShopLogger::eraseAllLogs();

        self::assertTrue(PrestaShopLogger::addLog(self::MESSAGE, PrestaShopLogger::LOG_SEVERITY_LEVEL_ERROR));
        self::assertSame(1, $this->countLogs());
    }

    private function clearRequestCache(): void
    {
        (new ReflectionProperty(PrestaShopLogger::class, 'is_present'))->setValue(null, []);
    }

    private function countLogs(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'log WHERE message = "' . pSQL(self::MESSAGE) . '"'
        );
    }
}

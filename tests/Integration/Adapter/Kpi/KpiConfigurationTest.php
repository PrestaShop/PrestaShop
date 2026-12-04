<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Kpi;

use Configuration as LegacyConfiguration;
use Db;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\Configuration\KpiConfiguration;
use PrestaShop\PrestaShop\Adapter\Kpi\AbandonedCartKpi;
use PrestaShop\PrestaShop\Adapter\Kpi\AverageOrderValueKpi;
use PrestaShop\PrestaShop\Adapter\Kpi\ConversionRateKpi;
use PrestaShop\PrestaShop\Adapter\Kpi\NetProfitPerVisitKpi;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use ReflectionObject;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The KPI widgets read their cache through KpiConfiguration, which is the only configuration adapter
 * that looks at configuration_kpi. If a KPI adapter is handed the ordinary Configuration, or if that
 * adapter cannot reach the KPI table, every lookup answers null and the cache is never a hit.
 */
class KpiConfigurationTest extends KernelTestCase
{
    private const KEY = 'TEST_KPI_CONFIGURATION_KEY';
    private const VALUE = 'cached';
    private const WRITTEN_KEY = 'TEST_KPI_CONFIGURATION_WRITTEN_KEY';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::deleteKey();
        Db::getInstance()->insert('configuration_kpi', [
            'name' => self::KEY,
            'value' => self::VALUE,
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['configuration', 'configuration_kpi'] as $table) {
            Db::getInstance()->delete($table, 'name = "' . self::WRITTEN_KEY . '"');
        }
        LegacyConfiguration::resetStaticCache();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        self::deleteKey();
        parent::tearDownAfterClass();
    }

    public function testItReadsAKeyThatOnlyExistsInTheKpiTable(): void
    {
        self::bootKernel();

        $kpiConfiguration = self::getContainer()->get('prestashop.adapter.legacy.kpi_configuration');

        self::assertSame(
            self::VALUE,
            $kpiConfiguration->get(self::KEY),
            'KpiConfiguration must read configuration_kpi, otherwise every KPI cache lookup is a miss'
        );
    }

    public function testItWritesToTheKpiTableOnly(): void
    {
        $this->getKpiConfiguration()->set(self::WRITTEN_KEY, '42%');

        self::assertSame(['configuration' => 0, 'configuration_kpi' => 1], $this->countWrittenRows());
    }

    public function testItDoesNotSeeAKeyOfTheRegularTable(): void
    {
        self::assertTrue($this->getKpiConfiguration()->has(self::KEY));

        $this->writeRow('configuration');
        LegacyConfiguration::resetStaticCache();

        self::assertFalse($this->getKpiConfiguration()->has(self::WRITTEN_KEY));
    }

    public function testItRemovesFromTheKpiTableOnly(): void
    {
        $this->writeRow('configuration');
        $this->writeRow('configuration_kpi');

        $this->getKpiConfiguration()->remove(self::WRITTEN_KEY);

        self::assertSame(['configuration' => 1, 'configuration_kpi' => 0], $this->countWrittenRows());
    }

    public function testItDeletesFromAShopOfTheKpiTableOnly(): void
    {
        $this->writeRow('configuration', 1);
        $this->writeRow('configuration_kpi', 1);

        $this->getKpiConfiguration()->deleteFromContext(self::WRITTEN_KEY, ShopConstraint::shop(1));

        self::assertSame(['configuration' => 1, 'configuration_kpi' => 0], $this->countWrittenRows());
    }

    public function testTheRegularTableIsUsedAgainAfterwards(): void
    {
        $this->getKpiConfiguration()->get(self::WRITTEN_KEY);
        self::getContainer()->get('prestashop.adapter.legacy.configuration')->set(self::WRITTEN_KEY, 'plain');

        self::assertSame(['configuration' => 1, 'configuration_kpi' => 0], $this->countWrittenRows());
    }

    private function getKpiConfiguration(): KpiConfiguration
    {
        self::bootKernel();

        return self::getContainer()->get('prestashop.adapter.legacy.kpi_configuration');
    }

    private function writeRow(string $table, ?int $shopId = null): void
    {
        Db::getInstance()->insert($table, [
            'name' => self::WRITTEN_KEY,
            'value' => '42%',
            'id_shop' => $shopId,
            'id_shop_group' => $shopId,
            'date_add' => date('Y-m-d H:i:s'),
            'date_upd' => date('Y-m-d H:i:s'),
        ], true);
    }

    private function countWrittenRows(): array
    {
        $count = [];
        foreach (['configuration', 'configuration_kpi'] as $table) {
            $count[$table] = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . $table . ' WHERE name = "' . self::WRITTEN_KEY . '"',
                false
            );
        }

        return $count;
    }

    /**
     * @dataProvider provideKpiAdapters
     */
    public function testTheKpiAdaptersAreGivenTheKpiConfiguration(string $kpiClass): void
    {
        self::bootKernel();

        $kpi = self::getContainer()->get($kpiClass);
        $configurations = [];
        foreach ((new ReflectionObject($kpi))->getProperties() as $property) {
            $property->setAccessible(true);
            $value = $property->getValue($kpi);
            if ($value instanceof Configuration) {
                $configurations[$property->getName()] = $value;
            }
        }

        self::assertNotEmpty($configurations, $kpiClass . ' holds no configuration to check');
        foreach ($configurations as $name => $configuration) {
            self::assertInstanceOf(
                KpiConfiguration::class,
                $configuration,
                sprintf('%s::$%s must be the KPI configuration, or the cached values are unreachable', $kpiClass, $name)
            );
        }
    }

    public function provideKpiAdapters(): array
    {
        return [
            [ConversionRateKpi::class],
            [AbandonedCartKpi::class],
            [AverageOrderValueKpi::class],
            [NetProfitPerVisitKpi::class],
        ];
    }

    private static function deleteKey(): void
    {
        Db::getInstance()->delete('configuration_kpi', 'name = "' . pSQL(self::KEY) . '"');
    }
}

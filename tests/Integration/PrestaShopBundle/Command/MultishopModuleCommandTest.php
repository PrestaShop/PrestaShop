<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Command;

use Configuration;
use Doctrine\DBAL\Connection;
use Module;
use PrestaShop\PrestaShop\Core\Multistore\MultistoreConfig;
use PrestaShopBundle\Console\PrestaShopApplication;
use Shop;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @group isolatedProcess
 */
class MultishopModuleCommandTest extends KernelTestCase
{
    private const MODULE_NAME = 'testnooverride';

    public function testEnableModuleOnlyInSelectedShop(): void
    {
        self::bootKernel();
        global $kernel;
        $kernel = self::$kernel;

        $connection = self::$kernel->getContainer()->get('doctrine.dbal.default_connection');
        $prefix = self::$kernel->getContainer()->getParameter('database_prefix');
        $filesystem = new Filesystem();
        $moduleDir = _PS_MODULE_DIR_ . self::MODULE_NAME;
        $fixtureDir = _PS_ROOT_DIR_ . '/tests/Resources/modules_tests/' . self::MODULE_NAME;

        $this->assertDirectoryExists($fixtureDir);
        $this->assertDirectoryDoesNotExist($moduleDir);
        $this->assertFalse($connection->fetchOne(
            'SELECT id_module FROM ' . $prefix . 'module WHERE name = ?',
            [self::MODULE_NAME]
        ));

        $configurationRows = $connection->fetchAllAssociative(
            'SELECT id_configuration, value FROM ' . $prefix . 'configuration WHERE name = ?',
            [MultistoreConfig::FEATURE_STATUS]
        );
        $newConfigurationId = null;
        $moduleId = null;
        $shopIds = [];
        $hadRemoteAddress = array_key_exists('REMOTE_ADDR', $_SERVER);
        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? null;

        // Legacy Db and Doctrine use separate connections, so fixtures must be visible to both.
        try {
            $filesystem->mirror($fixtureDir, $moduleDir);

            if ($configurationRows === []) {
                $connection->insert($prefix . 'configuration', [
                    'name' => MultistoreConfig::FEATURE_STATUS,
                    'value' => '1',
                    'date_add' => '2020-01-01 00:00:00',
                    'date_upd' => '2020-01-01 00:00:00',
                ]);
                $newConfigurationId = (int) $connection->lastInsertId();
            } else {
                $connection->update($prefix . 'configuration', ['value' => '1'], ['name' => MultistoreConfig::FEATURE_STATUS]);
            }

            $template = $connection->fetchAssociative(
                'SELECT id_shop_group, id_category, theme_name FROM ' . $prefix . 'shop WHERE active = 1 AND deleted = 0 ORDER BY id_shop LIMIT 1'
            );
            $this->assertIsArray($template);

            foreach (['First', 'Second'] as $name) {
                $connection->insert($prefix . 'shop', [
                    'id_shop_group' => $template['id_shop_group'],
                    'id_category' => $template['id_category'],
                    'theme_name' => $template['theme_name'],
                    'name' => 'CLI module test ' . $name,
                    'color' => 'red',
                    'active' => 1,
                    'deleted' => 0,
                ]);
                $shopIds[] = (int) $connection->lastInsertId();
            }

            $connection->insert($prefix . 'module', ['name' => self::MODULE_NAME, 'active' => 0, 'version' => '1.0']);
            $moduleId = (int) $connection->lastInsertId();

            Configuration::resetStaticCache();
            Shop::resetStaticCache();
            Shop::resetContext();
            Shop::setContext(Shop::CONTEXT_ALL);

            $this->assertTrue(Module::isInstalled(self::MODULE_NAME));
            $this->assertSame([], $this->moduleShopIds($connection, $prefix, $moduleId));

            // PHPUnit isolated processes may lack STDIN while the legacy bootstrap sets REMOTE_ADDR.
            unset($_SERVER['REMOTE_ADDR']);
            $application = new PrestaShopApplication(self::$kernel);
            $application->setAutoExit(false);
            $output = new BufferedOutput();
            $status = $application->run(new ArgvInput([
                'console', 'prestashop:module', 'enable', self::MODULE_NAME, '--id_shop=' . $shopIds[1],
            ]), $output);

            $this->assertSame(Command::SUCCESS, $status, $output->fetch());
            $this->assertSame([$shopIds[1]], $this->moduleShopIds($connection, $prefix, $moduleId));
        } finally {
            if ($hadRemoteAddress) {
                $_SERVER['REMOTE_ADDR'] = $remoteAddress;
            } else {
                unset($_SERVER['REMOTE_ADDR']);
            }
            if ($moduleId !== null) {
                $connection->delete($prefix . 'module_shop', ['id_module' => $moduleId]);
                $connection->delete($prefix . 'module', ['id_module' => $moduleId]);
            }
            foreach ($shopIds as $shopId) {
                $connection->delete($prefix . 'shop', ['id_shop' => $shopId]);
            }
            if ($newConfigurationId !== null) {
                $connection->delete($prefix . 'configuration', ['id_configuration' => $newConfigurationId]);
            }
            foreach ($configurationRows as $row) {
                $connection->update($prefix . 'configuration', ['value' => $row['value']], ['id_configuration' => $row['id_configuration']]);
            }
            $filesystem->remove($moduleDir);
            Configuration::resetStaticCache();
            Shop::resetStaticCache();
            Shop::resetContext();
        }
    }

    /**
     * @return int[]
     */
    private function moduleShopIds(Connection $connection, string $prefix, int $moduleId): array
    {
        return array_map('intval', $connection->fetchFirstColumn(
            'SELECT id_shop FROM ' . $prefix . 'module_shop WHERE id_module = ? ORDER BY id_shop',
            [$moduleId]
        ));
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Module;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataProvider;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use PrestaShop\PrestaShop\Core\Module\ModuleCollection;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\Routing\Router;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminModuleDataProviderTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('admin_module_data_provider_test_', true);
        (new FrozenModuleRegistry($this->projectDir))->freeze(['frozen']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testFrozenModuleKeepsTheUpdateNoticeButLosesTheUpgradeAction(): void
    {
        $frozen = $this->getUpgradableModule('frozen');
        $notFrozen = $this->getUpgradableModule('not_frozen');

        $this->getDataProvider()->setActionUrls(ModuleCollection::createFrom([$frozen, $notFrozen]));

        $this->assertTrue($frozen->getAttributes()->get('is_frozen'));
        $this->assertTrue($frozen->getAttributes()->get('frozen_upgrade_available'));
        $this->assertArrayNotHasKey('upgrade', $frozen->getAttributes()->get('urls'));
        $this->assertNull($frozen->getAttributes()->get('upload_url'));

        $this->assertFalse($notFrozen->getAttributes()->get('is_frozen'));
        $this->assertFalse($notFrozen->getAttributes()->get('frozen_upgrade_available'));
        $this->assertArrayHasKey('upgrade', $notFrozen->getAttributes()->get('urls'));
        $this->assertNotNull($notFrozen->getAttributes()->get('upload_url'));
    }

    private function getDataProvider(): AdminModuleDataProvider
    {
        $router = $this->createMock(Router::class);
        $router->method('generate')->willReturn('/url');

        $dataProvider = new AdminModuleDataProvider(
            $this->createMock(ModuleDataProvider::class),
            $this->createMock(TranslatorInterface::class),
            null,
            null,
            new FrozenModuleRegistry($this->projectDir)
        );
        $dataProvider->setRouter($router);

        return $dataProvider;
    }

    private function getUpgradableModule(string $name): Module
    {
        $attributes = new ParameterBag(['name' => $name, 'download_url' => 'https://example.com/' . $name . '.zip']);
        $module = $this->createMock(Module::class);
        $module->method('getAttributes')->willReturn($attributes);
        $module->method('getDatabaseAttributes')->willReturn(new ParameterBag(['active' => 1]));
        $module->method('isInstalled')->willReturn(true);
        $module->method('isActive')->willReturn(true);
        $module->method('canBeUpgraded')->willReturn(true);

        return $module;
    }
}

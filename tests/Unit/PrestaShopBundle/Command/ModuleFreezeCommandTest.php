<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use PrestaShopBundle\Command\ModuleFreezeCommand;
use PrestaShopBundle\Command\ModuleUnfreezeCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class ModuleFreezeCommandTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('module_freeze_command_test_', true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testFreezeThenUnfreezeSeveralModules(): void
    {
        $freeze = new CommandTester(new ModuleFreezeCommand(new FrozenModuleRegistry($this->projectDir)));
        $this->assertSame(Command::SUCCESS, $freeze->execute(['modules' => ['vendormodule', 'ps_checkout', 'ps_banner']]));
        $this->assertStringContainsString('ps_banner, ps_checkout, vendormodule', $freeze->getDisplay());

        $unfreeze = new CommandTester(new ModuleUnfreezeCommand(new FrozenModuleRegistry($this->projectDir)));
        $this->assertSame(Command::SUCCESS, $unfreeze->execute(['modules' => ['ps_checkout', 'ps_banner']]));

        $this->assertSame(['vendormodule'], (new FrozenModuleRegistry($this->projectDir))->getFrozenModules());
    }

    public function testUnfreezeLastModuleLeavesAnEmptyList(): void
    {
        (new FrozenModuleRegistry($this->projectDir))->freeze(['vendormodule']);

        $unfreeze = new CommandTester(new ModuleUnfreezeCommand(new FrozenModuleRegistry($this->projectDir)));
        $this->assertSame(Command::SUCCESS, $unfreeze->execute(['modules' => ['vendormodule']]));
        $this->assertStringContainsString(FrozenModuleRegistry::FILE_PATH . ': none', $unfreeze->getDisplay());
    }

    public function testFreezeFailsOnInvalidModuleName(): void
    {
        $freeze = new CommandTester(new ModuleFreezeCommand(new FrozenModuleRegistry($this->projectDir)));

        $this->assertSame(Command::FAILURE, $freeze->execute(['modules' => ['ps_checkout', '../config']]));
        $this->assertFileDoesNotExist($this->projectDir . '/' . FrozenModuleRegistry::FILE_PATH);
    }
}

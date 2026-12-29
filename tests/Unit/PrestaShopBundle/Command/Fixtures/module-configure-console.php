<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

use PrestaShop\PrestaShop\Adapter\Module\Configuration\ModuleSelfConfigurator;
use PrestaShop\PrestaShop\Adapter\Module\Module;
use PrestaShop\PrestaShop\Core\Module\ModuleInterface;
use PrestaShop\PrestaShop\Core\Module\ModuleRepository;

require dirname(__DIR__, 5) . '/vendor/autoload.php';
require dirname(__DIR__, 3) . '/bootstrap.php';

if (($argv[1] ?? null) !== 'prestashop:module:configure' || !in_array('--id_shop_group=2', $argv, true)) {
    exit(2);
}

$module = end($argv);
$file = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--config-file=')) {
        $prefix = '--config-file=' . $module . ':';
        if (!str_starts_with($argument, $prefix)) {
            exit(2);
        }
        $file = substr($argument, strlen($prefix));
    }
}

$repository = new class() extends ModuleRepository {
    public function __construct()
    {
    }

    public function getModule(string $moduleName): ModuleInterface
    {
        return new class(['name' => $moduleName]) extends Module {
            public function hasValidInstance(): bool
            {
                return true;
            }
        };
    }
};
$configurator = new class($repository) extends ModuleSelfConfigurator {
    public function __construct(ModuleRepository $repository)
    {
        $this->moduleRepository = $repository;
    }
};
$configurator->module($module);
$configurator->file($file ?? dirname(__DIR__, 4) . '/Resources/modules/bankwire/self_config.yml');

if (!$configurator->configure()) {
    fwrite(STDERR, 'Cannot configure module ' . $module . ".\n");
    exit(1);
}

fwrite(STDOUT, 'Configuration successfully applied to module ' . $module . ".\n");

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

use PrestaShop\PrestaShop\Adapter\Cache\Clearer\SymfonyCacheClearer;
use PrestaShopBundle\Cache\LegacyCacheClearer;
use Psr\Log\NullLogger;

if (
    !in_array($argv[1] ?? null, ['prestashop:module:install', 'prestashop:module:upgrade'], true)
    || !in_array('--skip-overrides', $argv, true)
    || getenv('PS_DEFER_SYMFONY_CACHE_CLEAR') !== '1'
    || ($argv[1] === 'prestashop:module:install' && !in_array('--id_shop_group=2', $argv, true))
) {
    exit(2);
}

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$cacheRoot = getenv(AppKernel::MODULE_ACTION_CACHE_DIR_ENV);
$cacheDir = (new AdminKernel('prod', false))->getBuildDir();
if ($cacheRoot === false || !is_dir($cacheRoot) || $cacheDir !== $cacheRoot . '/prod/admin' || file_exists($cacheDir)) {
    exit(2);
}
mkdir($cacheDir, 0700, true);

// A child must return from clear() before it tries to lock the shared container.
$kernel = new class() {
    public function getEnvironment(): string
    {
        throw new LogicException('An isolated child attempted to clear the shared Symfony cache.');
    }
};
(new SymfonyCacheClearer([], new NullLogger(), new LegacyCacheClearer(__DIR__)))->clear();

function upgrade_module_2_0_0(string $module, ?string $source): bool
{
    if ($module === 'broken') {
        fwrite(STDERR, "broken upgrade failed\n");

        return false;
    }

    fwrite(STDOUT, $module . ' upgraded' . ($source === null ? '' : ' from ' . $source) . "\n");

    return true;
}

$module = end($argv);
$prefix = '--from-zip=' . $module . ':';
$source = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--from-zip=')) {
        if (!str_starts_with($argument, $prefix)) {
            exit(2);
        }
        $source = substr($argument, strlen($prefix));
    }
}

exit(upgrade_module_2_0_0($module, $source) ? 0 : 1);

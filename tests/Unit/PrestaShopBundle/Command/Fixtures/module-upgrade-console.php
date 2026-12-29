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
    ($argv[1] ?? null) !== 'prestashop:module:upgrade'
    || !in_array('--skip-overrides', $argv, true)
    || getenv('PS_DEFER_SYMFONY_CACHE_CLEAR') !== '1'
) {
    exit(2);
}

require dirname(__DIR__, 5) . '/vendor/autoload.php';

// A child must return from clear() before it tries to lock the shared container.
$kernel = new class() {
    public function getEnvironment(): string
    {
        throw new LogicException('An isolated child attempted to clear the shared Symfony cache.');
    }
};
(new SymfonyCacheClearer([], new NullLogger(), new LegacyCacheClearer(__DIR__)))->clear();

function upgrade_module_2_0_0(string $module): bool
{
    if ($module === 'broken') {
        fwrite(STDERR, "broken upgrade failed\n");

        return false;
    }

    fwrite(STDOUT, $module . " upgraded\n");

    return true;
}

exit(upgrade_module_2_0_0(end($argv)) ? 0 : 1);

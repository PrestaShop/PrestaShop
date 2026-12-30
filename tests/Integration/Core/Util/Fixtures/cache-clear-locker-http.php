<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

require dirname(__DIR__, 5) . '/vendor/autoload.php';

use PrestaShop\PrestaShop\Core\Util\CacheClearLocker;

$locker = new class() extends CacheClearLocker {
    protected static function getProjectDir(): string
    {
        return (string) getenv('PS_CACHE_LOCKER_TEST_PROJECT_DIR');
    }
};

if (!$locker::waitUntilUnlocked('prod', 'admin')) {
    exit(1);
}

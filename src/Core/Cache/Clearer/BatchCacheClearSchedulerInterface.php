<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Cache\Clearer;

interface BatchCacheClearSchedulerInterface
{
    /**
     * Wait for the shared cache locks and schedule a refresh at shutdown.
     * Return false if the batch cannot safely start.
     */
    public function scheduleForBatch(): bool;
}

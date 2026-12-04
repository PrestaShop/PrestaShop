<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Order\CommandHandler;

use PrestaShop\PrestaShop\Core\Domain\Order\Command\SendOrderConfirmationCommand;

interface SendOrderConfirmationHandlerInterface
{
    /**
     * Send the confirmation for the selected order.
     */
    public function handle(SendOrderConfirmationCommand $command): void;
}

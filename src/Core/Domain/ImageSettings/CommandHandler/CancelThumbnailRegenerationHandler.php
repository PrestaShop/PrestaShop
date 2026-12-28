<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\CancelThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult\ThumbnailRegenerationState;

#[AsCommandHandler]
final class CancelThumbnailRegenerationHandler implements CancelThumbnailRegenerationHandlerInterface
{
    public function __construct(private readonly ThumbnailRegenerationProcessor $processor)
    {
    }

    public function handle(CancelThumbnailRegenerationCommand $command): ThumbnailRegenerationState
    {
        return new ThumbnailRegenerationState($this->processor->cancel(
            $command->runId,
            $command->employeeId,
        ));
    }
}

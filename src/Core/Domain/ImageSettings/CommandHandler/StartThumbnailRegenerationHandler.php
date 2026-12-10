<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\StartThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult\ThumbnailRegenerationState;

#[AsCommandHandler]
final class StartThumbnailRegenerationHandler implements StartThumbnailRegenerationHandlerInterface
{
    public function __construct(private readonly ThumbnailRegenerationProcessor $processor)
    {
    }

    public function handle(StartThumbnailRegenerationCommand $command): ThumbnailRegenerationState
    {
        return new ThumbnailRegenerationState($this->processor->start(
            $command->requestId,
            $command->employeeId,
            $command->image,
            $command->imageTypeId,
            $command->erasePreviousImages,
            $command->shopConstraint,
            $command->shopId,
        ));
    }
}

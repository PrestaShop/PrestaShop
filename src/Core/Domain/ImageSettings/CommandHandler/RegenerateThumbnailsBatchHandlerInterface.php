<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler;

use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsBatchCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult\ThumbnailRegenerationState;

interface RegenerateThumbnailsBatchHandlerInterface
{
    public function handle(RegenerateThumbnailsBatchCommand $command): ThumbnailRegenerationState;
}

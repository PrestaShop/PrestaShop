<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult;

final class ThumbnailRegenerationState
{
    public function __construct(private readonly array $state)
    {
    }

    public function toArray(): array
    {
        return $this->state;
    }
}

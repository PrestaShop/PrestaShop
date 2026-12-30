<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryHandler;

use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query\GetProfilePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ProfilePermissions;

interface GetProfilePermissionsHandlerInterface
{
    public function handle(GetProfilePermissions $query): ProfilePermissions;
}

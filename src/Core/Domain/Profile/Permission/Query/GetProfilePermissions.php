<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Query;

use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;

/**
 * Gets the permissions of one profile on the back office tabs and on the modules
 */
final class GetProfilePermissions
{
    private readonly ProfileId $profileId;

    /**
     * @throws ProfileConstraintException
     */
    public function __construct(int $profileId)
    {
        $this->profileId = new ProfileId($profileId);
    }

    public function getProfileId(): ProfileId
    {
        return $this->profileId;
    }
}

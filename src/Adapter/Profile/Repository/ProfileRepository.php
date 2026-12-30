<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Profile\Repository;

use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;
use PrestaShop\PrestaShop\Core\Repository\AbstractObjectModelRepository;
use Profile;

class ProfileRepository extends AbstractObjectModelRepository
{
    /**
     * @throws ProfileNotFoundException
     */
    public function get(ProfileId $profileId): Profile
    {
        /** @var Profile $profile */
        $profile = $this->getObjectModel($profileId->getValue(), Profile::class, ProfileNotFoundException::class);

        return $profile;
    }

    /**
     * @throws ProfileNotFoundException
     */
    public function assertProfileExists(ProfileId $profileId): void
    {
        $this->assertObjectModelExists($profileId->getValue(), 'profile', ProfileNotFoundException::class);
    }

    /**
     * @throws ProfileException
     */
    public function partialUpdate(Profile $profile, array $propertiesToUpdate): void
    {
        $this->partiallyUpdateObjectModel($profile, $propertiesToUpdate, ProfileException::class);
    }
}

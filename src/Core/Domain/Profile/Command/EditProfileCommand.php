<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Command;

use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;

/**
 * Edits existing Profile
 */
class EditProfileCommand extends AbstractProfileCommand
{
    /**
     * @var ProfileId
     */
    private $profileId;

    private ?string $avatarPath = null;

    /**
     * @param int $profileId
     * @param string[]|null $localizedNames Null leaves the names unchanged
     *
     * @throws ProfileException
     */
    public function __construct($profileId, ?array $localizedNames = null)
    {
        if (null !== $localizedNames) {
            parent::__construct($localizedNames);
        }
        $this->profileId = new ProfileId((int) $profileId);
    }

    /**
     * @return ProfileId
     */
    public function getProfileId()
    {
        return $this->profileId;
    }

    /**
     * @return string[]|null
     */
    public function getLocalizedNames()
    {
        return $this->localizedNames;
    }

    public function getAvatarPath(): ?string
    {
        return $this->avatarPath;
    }

    /**
     * @param string $avatarPath Path of a temporary file, removed once the avatar is saved
     */
    public function setAvatarPath(string $avatarPath): self
    {
        $this->avatarPath = $avatarPath;

        return $this;
    }
}

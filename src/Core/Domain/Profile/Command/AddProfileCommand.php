<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Domain\Profile\Command;

/**
 * Adds new profile
 */
class AddProfileCommand extends AbstractProfileCommand
{
    private ?string $avatarPath = null;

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

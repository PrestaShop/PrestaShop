<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Profile\CommandHandler;

use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\EditProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\CommandHandler\EditProfileHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;
use PrestaShop\PrestaShop\Core\Exception\TranslatedException;
use PrestaShopDatabaseException;
use PrestaShopException;
use Profile;

/**
 * Edits Profile using legacy object model
 */
#[AsCommandHandler]
final class EditProfileHandler implements EditProfileHandlerInterface
{
    /**
     * {@inheritdoc}
     */
    public function handle(EditProfileCommand $command)
    {
        $profile = $this->getProfile($command->getProfileId());
        $profile->name = $command->getLocalizedNames();

        // Validate the localized profile names.
        if (true !== ($error = $profile->validateFieldsLang(false, true))) {
            throw new ProfileException('Cannot edit Profile because it contains invalid data', 0, new TranslatedException((string) $error));
        }

        if (false === $profile->update()) {
            throw new ProfileException('Failed to edit Profile');
        }
    }

    /**
     * @param ProfileId $profileId
     *
     * @return Profile
     *
     * @throws ProfileNotFoundException
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    private function getProfile(ProfileId $profileId)
    {
        $profile = new Profile($profileId->getValue());

        if ($profile->id !== $profileId->getValue()) {
            throw new ProfileNotFoundException(sprintf('Profile with id "%s" was not found', $profileId->getValue()));
        }

        return $profile;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Profile\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Adapter\Image\ImageValidator;
use PrestaShop\PrestaShop\Adapter\Image\Uploader\ProfileImageUploader;
use PrestaShop\PrestaShop\Adapter\Profile\Repository\ProfileRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\EditProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\CommandHandler\EditProfileHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;

/**
 * Edits Profile using legacy object model
 */
#[AsCommandHandler]
final class EditProfileHandler implements EditProfileHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        private readonly ProfileRepository $profileRepository,
        private readonly ProfileImageUploader $avatarUploader,
        private readonly ImageValidator $imageValidator,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function handle(EditProfileCommand $command)
    {
        $profile = $this->profileRepository->get($command->getProfileId());

        if (null !== $command->getAvatarPath()) {
            $this->imageValidator->assertIsValidImageType($command->getAvatarPath());
            $this->imageValidator->assertFileUploadLimits($command->getAvatarPath());
        }

        if (null !== $command->getLocalizedNames()) {
            $propertiesToUpdate = [];
            $this->fillLocalizedValues($profile, 'name', $command->getLocalizedNames(), $propertiesToUpdate);

            if (false === $profile->validateFieldsLang(false)) {
                throw new ProfileException('Cannot edit Profile because it contains invalid data');
            }

            $this->profileRepository->partialUpdate($profile, $propertiesToUpdate);
        }

        if (null !== $command->getAvatarPath()) {
            $this->avatarUploader->upload((int) $profile->id, $command->getAvatarPath());
        }
    }
}

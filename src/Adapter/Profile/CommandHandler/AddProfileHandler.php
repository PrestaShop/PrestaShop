<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Profile\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Image\ImageValidator;
use PrestaShop\PrestaShop\Adapter\Image\Uploader\ProfileImageUploader;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\AddProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\CommandHandler\AddProfileHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileException;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;
use Profile;

/**
 * Adds new employee profile using legacy object model
 */
#[AsCommandHandler]
final class AddProfileHandler implements AddProfileHandlerInterface
{
    public function __construct(
        private readonly ProfileImageUploader $avatarUploader,
        private readonly ImageValidator $imageValidator,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function handle(AddProfileCommand $command)
    {
        if (null !== $command->getAvatarPath()) {
            $this->imageValidator->assertIsValidImageType($command->getAvatarPath());
            $this->imageValidator->assertFileUploadLimits($command->getAvatarPath());
        }

        $profile = new Profile();
        $profile->name = $command->getLocalizedNames();

        if (false === $profile->validateFieldsLang(false)) {
            throw new ProfileException('Cannot create Profile because it contains invalid data');
        }

        if (false === $profile->add()) {
            throw new ProfileException('Failed to create Profile');
        }

        if (null !== $command->getAvatarPath()) {
            $this->avatarUploader->upload((int) $profile->id, $command->getAvatarPath());
        }

        return new ProfileId((int) $profile->id);
    }
}

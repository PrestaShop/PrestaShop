<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler;

use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\AddProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\Command\EditProfileCommand;
use PrestaShop\PrestaShop\Core\Domain\Profile\ValueObject\ProfileId;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Saves or updates Profile using form data
 */
final class ProfileFormDataHandler implements FormDataHandlerInterface
{
    public function __construct(
        private readonly CommandBusInterface $bus,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function create(array $data)
    {
        $command = new AddProfileCommand($data['name']);
        if (($data['avatarUrl'] ?? null) instanceof UploadedFile) {
            $command->setAvatarPath($data['avatarUrl']->getPathname());
        }

        /** @var ProfileId $profileId */
        $profileId = $this->bus->handle($command);

        return $profileId->getValue();
    }

    /**
     * {@inheritdoc}
     */
    public function update($profileId, array $data)
    {
        $command = new EditProfileCommand($profileId, $data['name']);
        if (($data['avatarUrl'] ?? null) instanceof UploadedFile) {
            $command->setAvatarPath($data['avatarUrl']->getPathname());
        }

        $this->bus->handle($command);
    }
}

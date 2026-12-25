<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Domain\AbstractObjectModelHandler;
use PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationStorage;
use PrestaShop\PrestaShop\Adapter\ImageThumbnailsRegenerator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageNotDeletedException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\ImageTypeException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsTimeoutException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsWriteException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ImageDomain;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\ValueObject\ImageTypeId;
use PrestaShop\PrestaShop\Core\Language\LanguageRepositoryInterface;
use PrestaShopBundle\Entity\Repository\ImageTypeRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommandHandler]
final class RegenerateThumbnailsHandler extends AbstractObjectModelHandler implements RegenerateThumbnailsHandlerInterface
{
    /**
     * The optional storage preserves existing constructor calls;
     * instances created without it do not participate in regeneration locking.
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ImageTypeRepository $imageTypeRepository,
        private readonly LanguageRepositoryInterface $langRepository,
        private readonly ImageThumbnailsRegenerator $imageThumbnailsRegenerator,
        private readonly ?ThumbnailRegenerationStorage $thumbnailRegenerationStorage = null,
    ) {
    }

    /**
     * {@inheritdoc}
     *
     * @throws ImageTypeException
     * @throws RegenerateThumbnailsException
     */
    public function handle(RegenerateThumbnailsCommand $command): void
    {
        $lock = $this->thumbnailRegenerationStorage?->acquire();

        try {
            $this->thumbnailRegenerationStorage?->assertAvailable();

            $this->regenerate($command);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Full synchronous pipeline; handle() applies locking when storage is configured.
     */
    private function regenerate(RegenerateThumbnailsCommand $command): void
    {
        // Get all languages
        $languages = $this->langRepository->findAll();

        $commandImageDomain = ImageDomain::from($command->getImage());
        $imageTypeId = null;
        if ($command->getImageTypeId() > 0) {
            $imageTypeId = new ImageTypeId($command->getImageTypeId());
        }

        // Iterate all images categories with thumbnails
        foreach (ImageDomain::getDomainsWithThumbnails() as $imageDomain) {
            // Check if this kind of image is selected, if not, skip
            if ($commandImageDomain !== ImageDomain::ALL && $commandImageDomain !== $imageDomain) {
                continue;
            }

            // Getting formats generation (all if 'all' selected)
            if (!$imageTypeId instanceof ImageTypeId) {
                $criteria = [$imageDomain->value => 1];
            } else {
                $criteria = ['id' => $imageTypeId->getValue(), $imageDomain->value => 1];
            }
            $imageTypes = $this->imageTypeRepository->findBy($criteria);

            // If user asked to erase images, let's do it first
            if ($command->erasePreviousImages()) {
                $imagesDeleted = false;
                $deletionException = null;

                try {
                    $imagesDeleted = $this->imageThumbnailsRegenerator->deletePreviousImages(
                        $imageDomain->getDirectory(),
                        $imageTypes,
                        $imageDomain->isProduct()
                    );
                } catch (ImageNotDeletedException $e) {
                    $deletionException = $e;
                }

                if (!$imagesDeleted) {
                    throw new RegenerateThumbnailsWriteException(
                        $this->translator->trans(
                            'Cannot write images for this type: %1$s. Please check the %2$s folder\'s writing permissions.',
                            [$imageDomain->value, $imageDomain->getDirectory()],
                            'Admin.Design.Notification'
                        ),
                        0,
                        $deletionException
                    );
                }
            }

            // Regenerate images
            $errors = $this->imageThumbnailsRegenerator->regenerateNewImages(
                $imageDomain->getDirectory(),
                $imageTypes,
                $imageDomain->isProduct()
            );
            if (false === $errors) {
                throw new RegenerateThumbnailsWriteException(
                    $this->translator->trans(
                        'Cannot write images for this type: %1$s. Please check the %2$s folder\'s writing permissions.',
                        [$imageDomain->value, $imageDomain->getDirectory()],
                        'Admin.Design.Notification'
                    )
                );
            }
            if (is_array($errors) && count($errors) > 0) {
                if (in_array('timeout', $errors, true)) {
                    throw new RegenerateThumbnailsTimeoutException($this->translator->trans('Only part of the images have been regenerated. The server timed out before finishing.', [], 'Admin.Design.Notification'));
                }
                throw new RegenerateThumbnailsWriteException(implode("\n", $errors));
            }

            if (
                $imageDomain->isProduct()
                && $this->imageThumbnailsRegenerator->regenerateWatermark($imageDomain->getDirectory(), $imageTypes) === 'timeout'
            ) {
                throw new RegenerateThumbnailsTimeoutException($this->translator->trans('Server timed out. The watermark may not have been applied to all images.', [], 'Admin.Design.Notification'));
            }

            if ($this->imageThumbnailsRegenerator->regenerateNoPictureImages(
                $imageDomain->getDirectory(),
                $imageTypes,
                $languages
            )) {
                throw new RegenerateThumbnailsWriteException(
                    $this->translator->trans(
                        'Cannot write images for this type: %1$s. Please check the %2$s folder\'s writing permissions.',
                        [$imageDomain->value, $imageDomain->getDirectory()],
                        'Admin.Design.Notification'
                    )
                );
            }
        }
    }
}

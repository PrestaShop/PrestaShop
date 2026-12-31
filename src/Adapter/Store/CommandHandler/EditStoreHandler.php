<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Store\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Adapter\Image\ImageValidator;
use PrestaShop\PrestaShop\Adapter\Image\Uploader\StoreImageUploader;
use PrestaShop\PrestaShop\Adapter\Store\HoursEncoder;
use PrestaShop\PrestaShop\Adapter\Store\Validate\StoreValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Store\Command\EditStoreCommand;
use PrestaShop\PrestaShop\Core\Domain\Store\CommandHandler\EditStoreHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Store\Exception\StoreConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Store\Repository\StoreRepository;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\ImageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\ImageUploadException;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\UploadedImageConstraintException;
use PrestaShopDatabaseException;

#[AsCommandHandler]
final class EditStoreHandler implements EditStoreHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        private readonly StoreRepository $storeRepository,
        private readonly StoreImageUploader $imageUploader,
        private readonly ImageValidator $imageValidator,
        private readonly HoursEncoder $hoursEncoder,
        private readonly StoreValidator $storeValidator,
    ) {
    }

    /**
     * @throws ImageUploadException
     * @throws ImageFileNotFoundException
     * @throws UploadedImageConstraintException
     * @throws PrestaShopDatabaseException
     * @throws StoreConstraintException
     */
    public function handle(EditStoreCommand $command): void
    {
        $store = $this->storeRepository->get($command->getStoreId());

        if (null !== $command->getImagePath()) {
            $this->imageValidator->assertFileUploadLimits($command->getImagePath());
            $this->imageValidator->assertIsValidImageType($command->getImagePath());
        }

        $propertiesToUpdate = [];
        if (null !== $command->getCountryId()) {
            $store->id_country = $command->getCountryId();
            $propertiesToUpdate[] = 'id_country';
        }

        if ($command->isStateIdProvided()) {
            $store->id_state = $command->getStateId();
            $propertiesToUpdate[] = 'id_state';
        }

        $this->storeValidator->assertStateCountryConsistency((int) $store->id_country, $store->id_state);
        $this->storeValidator->assertCoordinates($command->getLatitude(), $command->getLongitude());

        if (null !== $command->getCity()) {
            $store->city = $command->getCity();
            $propertiesToUpdate[] = 'city';
        }
        if (null !== $command->getPostcode()) {
            $store->postcode = $command->getPostcode();
            $propertiesToUpdate[] = 'postcode';
        }
        if (null !== $command->getLatitude()) {
            $store->latitude = $command->getLatitude()->toPrecision(8);
            $propertiesToUpdate[] = 'latitude';
        }
        if (null !== $command->getLongitude()) {
            $store->longitude = $command->getLongitude()->toPrecision(8);
            $propertiesToUpdate[] = 'longitude';
        }
        if (null !== $command->getPhone()) {
            $store->phone = $command->getPhone();
            $propertiesToUpdate[] = 'phone';
        }
        if (null !== $command->getFax()) {
            $store->fax = $command->getFax();
            $propertiesToUpdate[] = 'fax';
        }
        if (null !== $command->getEmail()) {
            $store->email = $command->getEmail();
            $propertiesToUpdate[] = 'email';
        }
        if (null !== $command->getActive()) {
            $store->active = $command->getActive();
            $propertiesToUpdate[] = 'active';
        }
        if (null !== $command->getLocalizedNames()) {
            $this->fillLocalizedValues($store, 'name', $command->getLocalizedNames(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalizedAddress1()) {
            $this->fillLocalizedValues($store, 'address1', $command->getLocalizedAddress1(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalizedAddress2()) {
            $this->fillLocalizedValues($store, 'address2', $command->getLocalizedAddress2(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalizedNotes()) {
            $this->fillLocalizedValues($store, 'note', $command->getLocalizedNotes(), $propertiesToUpdate);
        }
        if (null !== $command->getLocalizedHours()) {
            $this->fillLocalizedValues($store, 'hours', $this->hoursEncoder->encode($command->getLocalizedHours()), $propertiesToUpdate);
        }

        if (null !== $command->getShopAssociation()) {
            $this->storeRepository->updateShopAssociation($store, $command->getShopAssociation());
        }

        if (!empty($propertiesToUpdate)) {
            // Only the shops of the store are updated: in a single shop context ObjectModel::update() would also
            // associate it with the context shop, even for a partial update
            $store->id_shop_list = $store->getAssociatedShops();
            $this->storeRepository->partialUpdate($store, $propertiesToUpdate, 0);
        }

        if (null !== $command->getImagePath()) {
            $this->imageUploader->upload($command->getStoreId()->getValue(), $command->getImagePath());
        }
    }
}

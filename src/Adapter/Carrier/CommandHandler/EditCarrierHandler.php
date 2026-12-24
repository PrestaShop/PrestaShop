<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Carrier\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Carrier\Repository\CarrierRepository;
use PrestaShop\PrestaShop\Adapter\Carrier\Update\CarrierPositionUpdater;
use PrestaShop\PrestaShop\Adapter\Carrier\Validate\CarrierValidator;
use PrestaShop\PrestaShop\Adapter\Domain\LocalizedObjectModelTrait;
use PrestaShop\PrestaShop\Adapter\File\Uploader\CarrierLogoFileUploader;
use PrestaShop\PrestaShop\Adapter\Shop\Repository\ShopRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Command\EditCarrierCommand;
use PrestaShop\PrestaShop\Core\Domain\Carrier\CommandHandler\EditCarrierHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CannotUpdateCarrierException;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\CarrierId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;

/**
 * Edit Carrier
 */
#[AsCommandHandler]
class EditCarrierHandler implements EditCarrierHandlerInterface
{
    use LocalizedObjectModelTrait;

    public function __construct(
        private readonly CarrierRepository $carrierRepository,
        private readonly CarrierLogoFileUploader $carrierLogoFileUploader,
        private readonly CarrierValidator $carrierValidator,
        private readonly ShopRepository $shopRepository,
        private readonly HookDispatcherInterface $hookDispatcher,
        private readonly CarrierPositionUpdater $carrierPositionUpdater,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function handle(EditCarrierCommand $command): CarrierId
    {
        $newCarrier = $this->carrierRepository->getEditableOrNewVersion($command->getCarrierId());
        $newCarrierId = new CarrierId($newCarrier->id);

        $propertiesToUpdate = [];

        // General information
        if (null !== $command->getName()) {
            $newCarrier->name = $command->getName();
            $propertiesToUpdate[] = 'name';
        }
        if (null !== $command->getGrade()) {
            $newCarrier->grade = $command->getGrade();
            $propertiesToUpdate[] = 'grade';
        }
        if (null !== $command->getTrackingUrl()) {
            $newCarrier->url = $command->getTrackingUrl();
            $propertiesToUpdate[] = 'url';
        }
        // The position is not assigned here: it is applied once the carrier is saved, so that the other carriers are
        // shifted instead of sharing a position with it
        if (null !== $command->getActive()) {
            $newCarrier->active = $command->getActive();
            $propertiesToUpdate[] = 'active';
        }
        if (null !== $command->getLocalizedDelay()) {
            $this->fillLocalizedValues($newCarrier, 'delay', $command->getLocalizedDelay(), $propertiesToUpdate);
        }
        if (null !== $command->getMaxWidth()) {
            $newCarrier->max_width = $command->getMaxWidth();
            $propertiesToUpdate[] = 'max_width';
        }
        if (null !== $command->getMaxHeight()) {
            $newCarrier->max_height = $command->getMaxHeight();
            $propertiesToUpdate[] = 'max_height';
        }
        if (null !== $command->getMaxDepth()) {
            $newCarrier->max_depth = $command->getMaxDepth();
            $propertiesToUpdate[] = 'max_depth';
        }
        if (null !== $command->getMaxWeight()) {
            $newCarrier->max_weight = $command->getMaxWeight();
            $propertiesToUpdate[] = 'max_weight';
        }

        // Shipping information
        if (null !== $command->hasAdditionalHandlingFee()) {
            $newCarrier->shipping_handling = $command->hasAdditionalHandlingFee();
            $propertiesToUpdate[] = 'shipping_handling';
        } else {
            // If carrier is free, we should not have shipping handling
            if ($command->isFree()) {
                $newCarrier->shipping_handling = false;
                $propertiesToUpdate[] = 'shipping_handling';
            }
        }

        if (null !== $command->isFree()) {
            $newCarrier->is_free = $command->isFree();
            $propertiesToUpdate[] = 'is_free';
        } else {
            // If carrier has additional handling fee, we should not have free shipping enabled
            if ($command->hasAdditionalHandlingFee()) {
                $newCarrier->is_free = false;
                $propertiesToUpdate[] = 'is_free';
            }
        }

        if ($command->getShippingMethod()) {
            $newCarrier->shipping_method = $command->getShippingMethod()->getValue();
            $propertiesToUpdate[] = 'shipping_method';
        }

        if (null !== $command->getRangeBehavior()) {
            $newCarrier->range_behavior = (bool) $command->getRangeBehavior()->getValue();
            $propertiesToUpdate[] = 'range_behavior';
        }

        $this->carrierValidator->validate($newCarrier);
        if ($command->getAssociatedGroupIds()) {
            $this->carrierValidator->validateGroupsExist($command->getAssociatedGroupIds());
        }
        if (null !== $command->getZones()) {
            $this->carrierValidator->validateZonesExist($command->getZones());
        }
        if ($command->getLogoPathName() !== null && $command->getLogoPathName() !== '') {
            $this->carrierValidator->validateLogoUpload($command->getLogoPathName());
        }
        if (!empty($command->getAssociatedShopIds())) {
            foreach ($command->getAssociatedShopIds() as $shopId) {
                $this->shopRepository->assertShopExists($shopId);
            }
        }

        $this->carrierRepository->partialUpdate(
            $newCarrier,
            $propertiesToUpdate,
            CannotUpdateCarrierException::FAILED_UPDATE_CARRIER
        );

        if ($command->getAssociatedGroupIds()) {
            $newCarrier->setGroups($command->getAssociatedGroupIds());
        }

        $this->carrierRepository->partialUpdate(
            $newCarrier,
            $propertiesToUpdate,
            CannotUpdateCarrierException::FAILED_UPDATE_CARRIER
        );

        if (null !== $command->getAssociatedShopIds()) {
            $this->carrierRepository->updateAssociatedShops($newCarrierId, array_map(fn (ShopId $shopId) => $shopId->getValue(), $command->getAssociatedShopIds()));
        }

        if (null !== $command->getPosition()) {
            $this->carrierPositionUpdater->updatePosition($newCarrierId, (int) $newCarrier->position, $command->getPosition());
        }

        if ($command->getLogoPathName() !== null) {
            $this->carrierLogoFileUploader->deleteOldFile($newCarrier->id);

            if ($command->getLogoPathName() !== '') {
                $this->carrierLogoFileUploader->upload($command->getLogoPathName(), $newCarrier->id);
            }
        }

        if (null !== $command->getZones()) {
            $this->carrierRepository->updateAssociatedZones($newCarrierId, $command->getZones());
        }

        $this->hookDispatcher->dispatchWithParameters(
            'actionCarrierUpdate',
            [
                'id_carrier' => (int) $command->getCarrierId()->getValue(),
                'carrier' => $newCarrier,
            ]
        );

        return $newCarrierId;
    }
}

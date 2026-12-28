<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Carrier\Validate;

use Carrier;
use ImageManager;
use PrestaShop\PrestaShop\Adapter\AbstractObjectModelValidator;
use PrestaShop\PrestaShop\Adapter\Customer\Group\Repository\GroupRepository;
use PrestaShop\PrestaShop\Adapter\Zone\Repository\ZoneRepository;
use PrestaShop\PrestaShop\Core\Domain\Carrier\Exception\CarrierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Zone\Exception\ZoneNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Zone\ValueObject\ZoneId;
use PrestaShop\PrestaShop\Core\Exception\CoreException;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\ImageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\MemoryLimitException;
use PrestaShop\PrestaShop\Core\Image\Uploader\Exception\UploadedImageConstraintException;
use Tools;

/**
 * Validates carrier properties using legacy object model
 */
class CarrierValidator extends AbstractObjectModelValidator
{
    /**
     * @deprecated Since 9.2.2, will be removed in the next major version.
     */
    protected const AVAILABLE_IMAGE_MIMETYPE = ['image/jpeg'];

    /**
     * @deprecated Since 9.2.2, will be removed in the next major version.
     */
    protected const MAX_IMAGE_SIZE_IN_BYTES = 8 * 1000000;

    public function __construct(
        private readonly GroupRepository $groupRepository,
        private readonly ZoneRepository $zoneRepository,
    ) {
    }

    /**
     * @param Carrier $carrier
     *
     * @throws CoreException
     */
    public function validate(Carrier $carrier): void
    {
        $this->validateGeneral($carrier);
        $this->validateShipping($carrier);
    }

    public function validateLogoUpload(string $filePath): void
    {
        if (!file_exists($filePath)) {
            throw new ImageFileNotFoundException('The uploaded image does not exist.');
        }

        // Check the logo against the server upload limit.
        $maxFileSize = Tools::getMaxUploadSize();
        if ($maxFileSize > 0 && filesize($filePath) > $maxFileSize) {
            throw new UploadedImageConstraintException(sprintf('Max file size allowed is "%s" bytes.', $maxFileSize), UploadedImageConstraintException::EXCEEDED_SIZE);
        }

        // Detect the image format from the contents because temporary uploads can have extensionless filenames.
        $imageInfo = @getimagesize($filePath);
        $extension = $imageInfo ? image_type_to_extension($imageInfo[2], false) : null;
        if (!in_array($extension, ImageManager::EXTENSIONS_SUPPORTED, true)) {
            throw new UploadedImageConstraintException(sprintf(
                'Unsupported carrier logo MIME type "%s". Supported extensions are: %s.',
                ImageManager::getMimeType($filePath),
                implode(', ', ImageManager::EXTENSIONS_SUPPORTED)
            ), UploadedImageConstraintException::UNRECOGNIZED_FORMAT);
        }

        if (!ImageManager::checkImageMemoryLimit($filePath)) {
            throw new MemoryLimitException('Cannot upload image due to memory restrictions');
        }
    }

    public function validateGroupsExist(array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            $this->groupRepository->assertGroupExists(new GroupId((int) $groupId));
        }
    }

    /**
     * @param int[] $zoneIds
     *
     * @throws ZoneNotFoundException
     */
    public function validateZonesExist(array $zoneIds): void
    {
        foreach ($zoneIds as $zoneId) {
            $this->zoneRepository->assertZoneExists(new ZoneId((int) $zoneId));
        }
    }

    /**
     * @throws CoreException
     */
    private function validateGeneral(Carrier $carrier): void
    {
        $this->validateObjectModelProperty($carrier, 'name', CarrierConstraintException::class, CarrierConstraintException::INVALID_NAME);
        $this->validateObjectModelProperty($carrier, 'grade', CarrierConstraintException::class, CarrierConstraintException::INVALID_GRADE);
        $this->validateObjectModelProperty($carrier, 'url', CarrierConstraintException::class, CarrierConstraintException::INVALID_TRACKING_URL);
        $this->validateObjectModelProperty($carrier, 'position', CarrierConstraintException::class, CarrierConstraintException::INVALID_POSITION);
        $this->validateObjectModelLocalizedProperty($carrier, 'delay', CarrierConstraintException::class, CarrierConstraintException::INVALID_DELAY);
        $this->validateObjectModelProperty($carrier, 'max_width', CarrierConstraintException::class, CarrierConstraintException::INVALID_MAX_WIDTH);
        $this->validateObjectModelProperty($carrier, 'max_height', CarrierConstraintException::class, CarrierConstraintException::INVALID_MAX_HEIGHT);
        $this->validateObjectModelProperty($carrier, 'max_depth', CarrierConstraintException::class, CarrierConstraintException::INVALID_MAX_DEPTH);
        $this->validateObjectModelProperty($carrier, 'max_weight', CarrierConstraintException::class, CarrierConstraintException::INVALID_MAX_WEIGHT);
    }

    /**
     * @throws CoreException
     */
    private function validateShipping(Carrier $carrier): void
    {
        $this->validateObjectModelProperty($carrier, 'shipping_handling', CarrierConstraintException::class, CarrierConstraintException::INVALID_SHIPPING_HANDLING);
        $this->validateObjectModelProperty($carrier, 'is_free', CarrierConstraintException::class, CarrierConstraintException::INVALID_IS_FREE);
        $this->validateObjectModelProperty($carrier, 'shipping_method', CarrierConstraintException::class, CarrierConstraintException::INVALID_SHIPPING_METHOD);
        $this->validateObjectModelProperty($carrier, 'range_behavior', CarrierConstraintException::class, CarrierConstraintException::INVALID_RANGE_BEHAVIOR);
        $this->validateObjectModelProperty($carrier, 'delivery_type', CarrierConstraintException::class, CarrierConstraintException::INVALID_DELIVERY_TYPE);

        // A Carrier cannot be both shipping handling and free
        if ($carrier->shipping_handling && $carrier->is_free) {
            throw new CarrierConstraintException(
                'Carrier cannot be both shipping handling and free',
                CarrierConstraintException::INVALID_HAS_ADDITIONAL_HANDLING_FEE_WITH_FREE_SHIPPING
            );
        }
    }
}

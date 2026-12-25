<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\AddBusinessEntityHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\AbstractBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityAddressCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityBillingAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityShippingAddress;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\State\Exception\StateConstraintException;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;

/**
 * Class AddBusinessEntityCommand is used to add a new business entity.
 *
 * @see AddBusinessEntityHandlerInterface
 *
 * @phpstan-import-type NewAddressData from AbstractBusinessEntityAddress
 */
class AddBusinessEntityCommand
{
    private readonly BusinessEntityIdentifierCollection $identifiers;

    /**
     * @var BusinessEntityAddressCollection<BusinessEntityBillingAddress, BusinessEntityShippingAddress>
     */
    private readonly BusinessEntityAddressCollection $addresses;

    /**
     * @param array<NewAddressData> $billingAddresses
     * @param array<NewAddressData> $shippingAddresses
     * @param array<array{businessIdentifierId: int, value: string}> $identifiers
     *
     * @throws BusinessEntityBillingAddressConstraintException
     * @throws BusinessEntityIdentifierConstraintException
     * @throws CountryConstraintException
     * @throws StateConstraintException
     */
    public function __construct(
        private readonly string $name,
        private readonly string $legalName,
        private readonly ?string $externalRef,
        private readonly bool $deliveryAuthorized,
        private readonly BusinessEntityStatus $status,
        private readonly int $shopId,
        private readonly int $customerGroupId,
        bool $billingAddressAsShippingAddress,
        array $billingAddresses,
        array $shippingAddresses,
        array $identifiers,
    ) {
        if ([] === $billingAddresses) {
            throw new BusinessEntityBillingAddressConstraintException(
                code: BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS
            );
        }

        $this->addresses = new BusinessEntityAddressCollection(
            $billingAddressAsShippingAddress,
            array_map(BusinessEntityBillingAddress::fromArray(...), array_values($billingAddresses)),
            array_map(BusinessEntityShippingAddress::fromArray(...), array_values($shippingAddresses)),
        );

        if (!$billingAddressAsShippingAddress && [] === $shippingAddresses) {
            throw new BusinessEntityBillingAddressConstraintException(
                code: BusinessEntityBillingAddressConstraintException::MISSING_SHIPPING_ADDRESS
            );
        }

        $this->identifiers = new BusinessEntityIdentifierCollection($identifiers);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLegalName(): string
    {
        return $this->legalName;
    }

    public function getExternalRef(): ?string
    {
        return $this->externalRef;
    }

    public function isDeliveryAuthorized(): bool
    {
        return $this->deliveryAuthorized;
    }

    public function getStatus(): BusinessEntityStatus
    {
        return $this->status;
    }

    public function getShopId(): int
    {
        return $this->shopId;
    }

    public function getCustomerGroupId(): int
    {
        return $this->customerGroupId;
    }

    /**
     * @return BusinessEntityAddressCollection<BusinessEntityBillingAddress, BusinessEntityShippingAddress>
     */
    public function getAddresses(): BusinessEntityAddressCollection
    {
        return $this->addresses;
    }

    public function getIdentifiers(): BusinessEntityIdentifierCollection
    {
        return $this->identifiers;
    }
}

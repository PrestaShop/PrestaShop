<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\Address;

use Address;
use PrestaShop\PrestaShop\Adapter\Address\Repository\AddressRepository;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\AbstractBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityAddressCollection;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\ExistingBusinessEntityAddress;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\B2B\BusinessEntityAddress;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use Psr\Log\LoggerInterface;
use Throwable;

final class BusinessEntityAddressUpdater
{
    public function __construct(
        private readonly AddressRepository $addressRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param BusinessEntityAddressCollection<AbstractBusinessEntityAddress|ExistingBusinessEntityAddress, AbstractBusinessEntityAddress|ExistingBusinessEntityAddress> $addresses
     *
     * @return array<AddressId>
     *
     * @throws BusinessEntityAddressNotFoundException
     * @throws UnableToCreateBusinessEntityAddress
     */
    public function update(BusinessEntity $businessEntity, BusinessEntityAddressCollection $addresses): array
    {
        $billingAddressAsShippingAddress = $addresses->isBillingAddressAsShippingAddress();
        $linkedBillingAddresses = $this->indexLinkedAddresses($businessEntity, AddressTypeEnum::billingTypes());
        $linkedShippingAddresses = $this->indexLinkedAddresses($businessEntity, AddressTypeEnum::separateShippingTypes());

        $assignments = [];
        foreach ($addresses->getBillingAddresses() as $address) {
            $target = $this->takeLinkedAddress($address, $linkedBillingAddresses);
            $assignments[] = [
                $target,
                $this->resolveBillingAddressType($target, $address->isDefault(), $billingAddressAsShippingAddress),
                $address->isDefault(),
            ];
        }
        foreach ($addresses->getShippingAddresses() as $address) {
            $assignments[] = [
                $this->takeLinkedAddress($address, $linkedShippingAddresses),
                AddressTypeEnum::DELIVERY,
                !$billingAddressAsShippingAddress && $address->isDefault(),
            ];
        }

        $createdAddressIds = [];
        foreach ($assignments as $index => [$target]) {
            if ($target instanceof AbstractBusinessEntityAddress) {
                $addressId = $this->createAddress($target, $createdAddressIds);
                $createdAddressIds[] = $addressId;
                $assignments[$index][0] = (new BusinessEntityAddress())->setAddressId($addressId->getValue());
            }
        }

        foreach ($assignments as [$businessEntityAddress, $addressType, $isDefault]) {
            $businessEntityAddress->setAddressType($addressType);
            $businessEntityAddress->setIsDefault($isDefault);
            $businessEntity->addBusinessEntityAddress($businessEntityAddress);
        }

        foreach ([...$linkedBillingAddresses, ...$linkedShippingAddresses] as $unlinkedAddress) {
            $businessEntity->removeBusinessEntityAddress($unlinkedAddress);
        }

        return $createdAddressIds;
    }

    /**
     * @param array<AddressId> $addressIds
     */
    public function deleteAddresses(array $addressIds): void
    {
        foreach ($addressIds as $addressId) {
            try {
                $this->addressRepository->delete($addressId);
            } catch (Throwable $e) {
                $this->logFailedRollback($addressId, $e);
            }
        }
    }

    private function logFailedRollback(AddressId $addressId, Throwable $failure): void
    {
        try {
            $this->logger->error(
                'Failed to roll back business entity address',
                [
                    'object_type' => 'Address',
                    'object_id' => $addressId->getValue(),
                    'exception' => $failure,
                ]
            );
        } catch (Throwable) {
        }
    }

    private function resolveBillingAddressType(
        AbstractBusinessEntityAddress|BusinessEntityAddress $target,
        bool $isDefault,
        bool $billingAddressAsShippingAddress,
    ): AddressTypeEnum {
        if ($isDefault) {
            return $billingAddressAsShippingAddress ? AddressTypeEnum::BOTH : AddressTypeEnum::INVOICE;
        }

        $staysNonDefaultBoth = $target instanceof BusinessEntityAddress
            && AddressTypeEnum::BOTH === $target->getAddressType()
            && !$target->isDefault();

        return $staysNonDefaultBoth ? AddressTypeEnum::BOTH : AddressTypeEnum::INVOICE;
    }

    /**
     * @param array<AddressTypeEnum> $addressTypes
     *
     * @return array<int, BusinessEntityAddress>
     */
    private function indexLinkedAddresses(BusinessEntity $businessEntity, array $addressTypes): array
    {
        $linkedAddresses = [];
        foreach ($businessEntity->getBusinessEntityAddresses() as $businessEntityAddress) {
            if (in_array($businessEntityAddress->getAddressType(), $addressTypes, true)) {
                $linkedAddresses[$businessEntityAddress->getAddressId()] = $businessEntityAddress;
            }
        }

        return $linkedAddresses;
    }

    /**
     * @param array<int, BusinessEntityAddress> $linkedAddresses
     *
     * @throws BusinessEntityAddressNotFoundException
     */
    private function takeLinkedAddress(
        AbstractBusinessEntityAddress|ExistingBusinessEntityAddress $address,
        array &$linkedAddresses,
    ): AbstractBusinessEntityAddress|BusinessEntityAddress {
        if ($address instanceof AbstractBusinessEntityAddress) {
            return $address;
        }

        $addressId = $address->getAddressId()->getValue();
        if (!isset($linkedAddresses[$addressId])) {
            throw new BusinessEntityAddressNotFoundException(
                sprintf('Address with id %d is not linked to this business entity for the submitted address type.', $addressId)
            );
        }

        $linkedAddress = $linkedAddresses[$addressId];
        unset($linkedAddresses[$addressId]);

        return $linkedAddress;
    }

    /**
     * @param array<AddressId> $createdAddressIds
     *
     * @throws UnableToCreateBusinessEntityAddress
     */
    private function createAddress(AbstractBusinessEntityAddress $address, array $createdAddressIds): AddressId
    {
        $modelAddress = new Address();
        $modelAddress->id_country = $address->getCountryId()->getValue();
        $modelAddress->alias = $address->getAlias();
        $modelAddress->lastname = 'business-entity';
        $modelAddress->firstname = 'business-entity';
        $modelAddress->address1 = $address->getAddress1();
        $modelAddress->address2 = $address->getAddress2();
        $modelAddress->city = $address->getCity();
        $modelAddress->postcode = $address->getPostcode();
        $modelAddress->id_state = $address->getStateId()->getValue();
        $modelAddress->phone = $address->getPhone();
        $modelAddress->phone_mobile = $address->getPhoneMobile();
        $modelAddress->dni = $address->getDni();

        try {
            return $this->addressRepository->add($modelAddress);
        } catch (Throwable $e) {
            $this->deleteAddresses($createdAddressIds);

            throw new UnableToCreateBusinessEntityAddress(previous: $e);
        }
    }
}

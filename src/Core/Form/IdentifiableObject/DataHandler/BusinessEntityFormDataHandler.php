<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Form\IdentifiableObject\DataHandler;

use PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler\AddBusinessEntityHandler;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\EditBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\AbstractBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityGeneralInformation;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityGeneralInformationType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityIdentifierType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityType;

/**
 * @phpstan-import-type NewAddressData from AbstractBusinessEntityAddress
 */
final class BusinessEntityFormDataHandler implements FormDataHandlerInterface
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly ShopContext $shopContext,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @see AddBusinessEntityHandler::handle
     */
    public function create(array $data): int
    {
        $generalInformationData = $data[BusinessEntityType::GENERAL_INFORMATION];
        $externalRef = $generalInformationData[BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF];
        $generalInformation = new BusinessEntityGeneralInformation(
            $generalInformationData[BusinessEntityGeneralInformationType::FIELD_NAME],
            $generalInformationData[BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME],
            '' === $externalRef ? null : $externalRef,
            $generalInformationData[BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED],
            $generalInformationData[BusinessEntityGeneralInformationType::FIELD_STATUS],
            (int) $data[BusinessEntityType::SHOP_ID],
            (int) $generalInformationData[BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID],
        );

        $command = new AddBusinessEntityCommand(
            $generalInformation->getName(),
            $generalInformation->getLegalName(),
            $generalInformation->getExternalRef(),
            $generalInformation->isDeliveryAuthorized(),
            $generalInformation->getStatus(),
            $this->resolveShopId($generalInformation->getShopId()),
            $generalInformation->getCustomerGroupId(),
            (bool) $data[BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS],
            $this->buildAddresses(
                $data[BusinessEntityType::BILLING_ADDRESS_TYPE] ?? [],
                (int) ($data[BusinessEntityType::DEFAULT_BILLING_ADDRESS] ?? 0)
            ),
            $this->buildAddresses(
                $data[BusinessEntityType::SHIPPING_ADDRESS_TYPE] ?? [],
                (int) ($data[BusinessEntityType::DEFAULT_SHIPPING_ADDRESS] ?? 0)
            ),
            $this->buildIdentifiers($generalInformationData),
        );

        return $this->commandBus->handle($command)->getValue();
    }

    /**
     * @param array<int|string, array<string, mixed>> $addressesData
     *
     * @return array<NewAddressData>
     */
    private function buildAddresses(array $addressesData, int $defaultIndex): array
    {
        $addresses = [];
        foreach ($addressesData as $index => $addressData) {
            $addresses[] = $this->buildAddress($addressData, (int) $index === $defaultIndex);
        }

        return $addresses;
    }

    /**
     * @param array<int|string, array<string, mixed>> $addressesData
     *
     * @return array<NewAddressData|array{addressId: int, default: bool}>
     */
    private function buildSubmittedAddresses(array $addressesData, int $defaultIndex): array
    {
        $addresses = [];
        foreach ($addressesData as $index => $addressData) {
            $isDefault = (int) $index === $defaultIndex;
            $addresses[] = !empty($addressData[BusinessEntityAddressType::FIELD_ADDRESS_ID])
                ? ['addressId' => (int) $addressData[BusinessEntityAddressType::FIELD_ADDRESS_ID], 'default' => $isDefault]
                : $this->buildAddress($addressData, $isDefault);
        }

        return $addresses;
    }

    /**
     * @param array<string, mixed> $addressData
     *
     * @return NewAddressData
     */
    private function buildAddress(array $addressData, bool $isDefault): array
    {
        return [
            'alias' => $addressData[BusinessEntityAddressType::FIELD_ALIAS] ?? '',
            'address1' => $addressData[BusinessEntityAddressType::FIELD_ADDRESS_1] ?? '',
            'address2' => $addressData[BusinessEntityAddressType::FIELD_ADDRESS_2] ?? null,
            'city' => $addressData[BusinessEntityAddressType::FIELD_CITY] ?? '',
            'postcode' => $addressData[BusinessEntityAddressType::FIELD_POSTCODE] ?? '',
            'countryId' => (int) ($addressData[BusinessEntityAddressType::FIELD_COUNTRY_ID] ?? 0),
            'default' => $isDefault,
            'stateId' => !empty($addressData[BusinessEntityAddressType::FIELD_STATE_ID])
                ? (int) $addressData[BusinessEntityAddressType::FIELD_STATE_ID]
                : null,
            'phone' => $addressData[BusinessEntityAddressType::FIELD_PHONE] ?? null,
            'phoneMobile' => $addressData[BusinessEntityAddressType::FIELD_PHONE_MOBILE] ?? null,
            'dni' => $addressData[BusinessEntityAddressType::FIELD_DNI] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $generalInformationData
     *
     * @return array<array{businessIdentifierId: int, value: string}>
     */
    private function buildIdentifiers(array $generalInformationData): array
    {
        $identifiers = [];

        foreach ($generalInformationData[BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS] ?? [] as $identifierData) {
            $identifiers[] = [
                'businessIdentifierId' => (int) ($identifierData[BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID] ?? 0),
                'value' => (string) ($identifierData[BusinessEntityIdentifierType::FIELD_VALUE] ?? ''),
            ];
        }

        return $identifiers;
    }

    private function resolveShopId(int $submittedShopId): int
    {
        if ($this->shopContext->isSingleShopContext()) {
            return $this->shopContext->getId();
        }

        return $submittedShopId;
    }

    /**
     * {@inheritDoc}
     */
    public function update($id, array $data): void
    {
        $generalInformationData = $data[BusinessEntityType::GENERAL_INFORMATION];
        $externalRef = $generalInformationData[BusinessEntityGeneralInformationType::FIELD_EXTERNAL_REF];

        $identifiersCommand = new SetBusinessEntityIdentifiersCommand(
            (int) $id,
            $this->buildIdentifiers($generalInformationData),
            $this->shopContext->getShopConstraint()
        );

        $editCommand = (new EditBusinessEntityCommand((int) $id))
            ->setName($generalInformationData[BusinessEntityGeneralInformationType::FIELD_NAME])
            ->setLegalName($generalInformationData[BusinessEntityGeneralInformationType::FIELD_LEGAL_NAME])
            ->setExternalRef('' === $externalRef ? null : $externalRef)
            ->setDeliveryAuthorized((bool) $generalInformationData[BusinessEntityGeneralInformationType::FIELD_DELIVERY_AUTHORIZED])
            ->setStatus($generalInformationData[BusinessEntityGeneralInformationType::FIELD_STATUS])
            ->setCustomerGroupId((int) $generalInformationData[BusinessEntityGeneralInformationType::FIELD_CUSTOMER_GROUP_ID]);

        $setAddressesCommand = new SetBusinessEntityAddressesCommand(
            (int) $id,
            (bool) $data[BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS],
            $this->buildSubmittedAddresses(
                $data[BusinessEntityType::BILLING_ADDRESS_TYPE] ?? [],
                (int) ($data[BusinessEntityType::DEFAULT_BILLING_ADDRESS] ?? 0)
            ),
            $this->buildSubmittedAddresses(
                $data[BusinessEntityType::SHIPPING_ADDRESS_TYPE] ?? [],
                (int) ($data[BusinessEntityType::DEFAULT_SHIPPING_ADDRESS] ?? 0)
            ),
            $this->shopContext->getShopConstraint(),
        );

        $this->commandBus->handle($setAddressesCommand);
        $this->commandBus->handle($identifiersCommand);
        $this->commandBus->handle($editCommand);
    }
}

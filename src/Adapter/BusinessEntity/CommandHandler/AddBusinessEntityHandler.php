<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler;

use PrestaShop\PrestaShop\Adapter\BusinessEntity\Address\BusinessEntityAddressUpdater;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\BusinessEntityAuditTrail;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\AddBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\AddBusinessEntityHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotAddBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShopBundle\Entity\B2B\BusinessEntity;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use Throwable;

#[AsCommandHandler]
final class AddBusinessEntityHandler implements AddBusinessEntityHandlerInterface
{
    public function __construct(
        private readonly BusinessEntityRepository $businessEntityRepository,
        private readonly BusinessEntityIdentifierUpdater $identifierUpdater,
        private readonly BusinessEntityAddressUpdater $addressUpdater,
        private readonly BusinessEntityAuditTrail $auditTrail,
    ) {
    }

    /**
     * @throws BusinessIdentifierNotFoundException
     * @throws CannotAddBusinessEntityException
     * @throws UnableToCreateBusinessEntityAddress
     */
    public function handle(AddBusinessEntityCommand $command): BusinessEntityId
    {
        $businessEntity = new BusinessEntity();
        $businessEntity->setName($command->getName());
        $businessEntity->setLegalName($command->getLegalName());
        $businessEntity->setExternalRef($command->getExternalRef());
        $businessEntity->setDeliveryAuthorized($command->isDeliveryAuthorized());
        $businessEntity->setStatus($command->getStatus());
        $businessEntity->setIdShop($command->getShopId());
        $businessEntity->setIdCustomerGroup($command->getCustomerGroupId());

        $this->identifierUpdater->update($businessEntity, $command->getIdentifiers());

        $createdAddressIds = $this->addressUpdater->update($businessEntity, $command->getAddresses());

        try {
            $this->businessEntityRepository->save($businessEntity);
        } catch (Throwable $e) {
            $this->addressUpdater->deleteAddresses($createdAddressIds);

            throw new CannotAddBusinessEntityException('Could not add business entity', 0, $e);
        }

        $businessEntityId = $businessEntity->getId();

        $this->auditTrail->logCreation($businessEntityId);

        return new BusinessEntityId($businessEntityId);
    }
}

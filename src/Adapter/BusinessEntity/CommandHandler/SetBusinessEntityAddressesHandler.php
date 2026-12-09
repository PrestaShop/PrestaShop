<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler;

use DateTime;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Address\BusinessEntityAddressUpdater;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\BusinessEntityAuditTrail;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityAddressesCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\SetBusinessEntityAddressesHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use Throwable;

#[AsCommandHandler]
final class SetBusinessEntityAddressesHandler implements SetBusinessEntityAddressesHandlerInterface
{
    public function __construct(
        private readonly BusinessEntityRepository $businessEntityRepository,
        private readonly BusinessEntityAddressUpdater $addressUpdater,
        private readonly ShopListResolverInterface $shopListResolver,
        private readonly BusinessEntityAuditTrail $auditTrail,
    ) {
    }

    /**
     * @throws BusinessEntityAddressNotFoundException
     * @throws BusinessEntityNotFoundException
     * @throws CannotUpdateBusinessEntityException
     * @throws UnableToCreateBusinessEntityAddress
     */
    public function handle(SetBusinessEntityAddressesCommand $command): void
    {
        $businessEntityId = $command->getBusinessEntityId()->getValue();

        $shopConstraint = $command->getShopConstraint();
        $shopIds = $shopConstraint->forAllShops() ? null : $this->shopListResolver->resolveShopIds($shopConstraint);
        $businessEntity = $this->businessEntityRepository->findById($businessEntityId, $shopIds);

        if (null === $businessEntity) {
            throw new BusinessEntityNotFoundException(sprintf('Business entity with id %d was not found.', $businessEntityId));
        }

        $storedAddresses = $businessEntity->getAddressValues();

        $createdAddressIds = $this->addressUpdater->update($businessEntity, $command->getAddresses());

        $submittedAddresses = $businessEntity->getAddressValues();
        if ($storedAddresses === $submittedAddresses) {
            return;
        }

        $businessEntity->setUpdatedAt(new DateTime());

        try {
            $this->businessEntityRepository->save($businessEntity);
        } catch (Throwable $e) {
            $this->addressUpdater->deleteAddresses($createdAddressIds);

            throw new CannotUpdateBusinessEntityException('Could not update business entity', 0, $e);
        }

        $this->auditTrail->logUpdate($businessEntityId, ['addresses' => ['old' => $storedAddresses, 'new' => $submittedAddresses]]);
    }
}

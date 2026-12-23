<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\CommandHandler;

use DateTime;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Identifier\BusinessEntityIdentifierUpdater;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\SetBusinessEntityIdentifiersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;
use PrestaShopBundle\Entity\Repository\BusinessEntityRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

#[AsCommandHandler]
final class SetBusinessEntityIdentifiersHandler implements SetBusinessEntityIdentifiersHandlerInterface
{
    public function __construct(
        private readonly BusinessEntityRepository $businessEntityRepository,
        private readonly BusinessEntityIdentifierUpdater $identifierUpdater,
        private readonly ShopListResolverInterface $shopListResolver,
        #[Autowire(service: 'prestashop.adapter.legacy.logger')]
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws BusinessEntityNotFoundException
     * @throws BusinessIdentifierNotFoundException
     * @throws CannotUpdateBusinessEntityException
     */
    public function handle(SetBusinessEntityIdentifiersCommand $command): void
    {
        $businessEntityId = $command->getBusinessEntityId()->getValue();
        $shopConstraint = $command->getShopConstraint();
        $shopIds = $shopConstraint->forAllShops() ? null : $this->shopListResolver->resolveShopIds($shopConstraint);
        $businessEntity = $this->businessEntityRepository->findById($businessEntityId, $shopIds);

        if (null === $businessEntity) {
            throw new BusinessEntityNotFoundException(sprintf('Business entity with id %d was not found.', $businessEntityId));
        }

        $storedValues = $businessEntity->getIdentifierValues();
        $submittedValues = $this->identifierUpdater->extractSubmittedValues($command->getIdentifiers());

        if ($storedValues === $submittedValues) {
            return;
        }

        $this->identifierUpdater->update($businessEntity, $command->getIdentifiers());
        $businessEntity->setUpdatedAt(new DateTime());

        try {
            $this->businessEntityRepository->save($businessEntity);
        } catch (Throwable $e) {
            throw new CannotUpdateBusinessEntityException('Could not update business entity', 0, $e);
        }

        $this->writeAuditTrail($businessEntityId, $storedValues, $submittedValues);
    }

    /**
     * @param array<int, string> $storedValues
     * @param array<int, string> $submittedValues
     */
    private function writeAuditTrail(int $businessEntityId, array $storedValues, array $submittedValues): void
    {
        try {
            $this->logger->info(
                'Business entity updated successfully ' . json_encode(
                    ['identifiers' => ['old' => $storedValues, 'new' => $submittedValues]],
                    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE
                ),
                [
                    'object_type' => 'BusinessEntity',
                    'object_id' => $businessEntityId,
                    'allow_duplicate' => true,
                ]
            );
        } catch (Throwable) {
        }
    }
}

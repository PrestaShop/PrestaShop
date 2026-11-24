<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\BusinessEntity\QueryHandler;

use PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository\BusinessEntityAddressRepository;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository\BusinessEntityIdentifierRepository;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetDuplicateBusinessIdentifiers;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryHandler\GetDuplicateBusinessIdentifiersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;

#[AsQueryHandler]
final class GetDuplicateBusinessIdentifiersHandler implements GetDuplicateBusinessIdentifiersHandlerInterface
{
    public function __construct(
        private readonly BusinessEntityIdentifierRepository $businessEntityIdentifierRepository,
        private readonly BusinessEntityAddressRepository $businessEntityAddressRepository,
        private readonly ShopListResolverInterface $shopListResolver,
    ) {
    }

    /**
     * @return array<DuplicateBusinessIdentifier>
     */
    public function handle(GetDuplicateBusinessIdentifiers $query): array
    {
        $shopConstraint = $query->getShopConstraint();
        $shopIds = $shopConstraint->forAllShops() ? null : $this->shopListResolver->resolveShopIds($shopConstraint);
        $countryId = $this->resolveCountryId($query, $shopIds);

        if (null === $countryId) {
            return [];
        }

        return $this->businessEntityIdentifierRepository->findUsedInDefaultBillingCountry(
            $query->getIdentifiers(),
            $countryId,
            $query->getExcludedBusinessEntityId()?->getValue(),
            $shopIds
        );
    }

    /**
     * @param array<int>|null $shopIds
     */
    private function resolveCountryId(GetDuplicateBusinessIdentifiers $query, ?array $shopIds): ?int
    {
        if (null !== $query->getCountryId()) {
            return $query->getCountryId()->getValue();
        }

        $excludedBusinessEntityId = $query->getExcludedBusinessEntityId();

        return null === $excludedBusinessEntityId
            ? null
            : $this->businessEntityAddressRepository->findDefaultBillingCountryId($excludedBusinessEntityId->getValue(), $shopIds);
    }
}

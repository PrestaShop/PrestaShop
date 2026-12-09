<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\BusinessEntity\QueryHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\QueryHandler\GetDuplicateBusinessIdentifiersHandler;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository\BusinessEntityAddressRepository;
use PrestaShop\PrestaShop\Adapter\BusinessEntity\Repository\BusinessEntityIdentifierRepository;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetDuplicateBusinessIdentifiers;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShop\PrestaShop\Core\Shop\ShopListResolverInterface;

class GetDuplicateBusinessIdentifiersHandlerTest extends TestCase
{
    private const SHOP_ID = 1;
    private const EDITED_BUSINESS_ENTITY_ID = 7;
    private const SUBMITTED_COUNTRY_ID = 3;
    private const STORED_COUNTRY_ID = 8;
    private const SUBMITTED_IDENTIFIERS = [['businessIdentifierId' => 4, 'value' => 'FR12345678901']];

    public function testTheSubmittedCountryWinsOverTheStoredOne(): void
    {
        $duplicates = [new DuplicateBusinessIdentifier('VAT number', 'FR12345678901', 'Holder')];

        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->expects($this->never())->method('findDefaultBillingCountryId');

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->once())
            ->method('findUsedInDefaultBillingCountry')
            ->with([new BusinessEntityIdentifierData(4, 'FR12345678901')], self::SUBMITTED_COUNTRY_ID, self::EDITED_BUSINESS_ENTITY_ID, [self::SHOP_ID])
            ->willReturn($duplicates);

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $this->buildShopListResolver());

        $this->assertSame(
            $duplicates,
            $handler->handle(new GetDuplicateBusinessIdentifiers(
                self::SUBMITTED_IDENTIFIERS,
                ShopConstraint::shop(self::SHOP_ID),
                self::SUBMITTED_COUNTRY_ID,
                self::EDITED_BUSINESS_ENTITY_ID
            ))
        );
    }

    public function testWithoutAnyCountryNothingIsLookedUp(): void
    {
        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->method('findDefaultBillingCountryId')->willReturn(null);

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->never())->method('findUsedInDefaultBillingCountry');

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $this->buildShopListResolver());

        $this->assertSame(
            [],
            $handler->handle(new GetDuplicateBusinessIdentifiers(
                self::SUBMITTED_IDENTIFIERS,
                ShopConstraint::shop(self::SHOP_ID),
                null,
                self::EDITED_BUSINESS_ENTITY_ID
            ))
        );
    }

    public function testAllShopsConstraintLooksAcrossEveryShop(): void
    {
        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->expects($this->once())
            ->method('findDefaultBillingCountryId')
            ->with(self::EDITED_BUSINESS_ENTITY_ID, null)
            ->willReturn(self::STORED_COUNTRY_ID);

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->once())
            ->method('findUsedInDefaultBillingCountry')
            ->with([new BusinessEntityIdentifierData(4, 'FR12345678901')], self::STORED_COUNTRY_ID, self::EDITED_BUSINESS_ENTITY_ID, null)
            ->willReturn([]);

        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->expects($this->never())->method('resolveShopIds');

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $shopListResolver);
        $handler->handle(new GetDuplicateBusinessIdentifiers(
            self::SUBMITTED_IDENTIFIERS,
            ShopConstraint::allShops(),
            null,
            self::EDITED_BUSINESS_ENTITY_ID
        ));
    }

    private function buildShopListResolver(): ShopListResolverInterface
    {
        $shopListResolver = $this->createMock(ShopListResolverInterface::class);
        $shopListResolver->method('resolveShopIds')
            ->with(ShopConstraint::shop(self::SHOP_ID))
            ->willReturn([self::SHOP_ID]);

        return $shopListResolver;
    }
}

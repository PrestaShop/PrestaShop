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
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetDuplicateBusinessIdentifiers;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;

class GetDuplicateBusinessIdentifiersHandlerTest extends TestCase
{
    private const SHOP_ID = 1;
    private const EDITED_BUSINESS_ENTITY_ID = 7;
    private const SUBMITTED_COUNTRY_ID = 3;
    private const STORED_COUNTRY_ID = 8;

    public function testTheSubmittedCountryWinsOverTheStoredOne(): void
    {
        $identifiers = [new BusinessEntityIdentifierData(4, 'FR12345678901')];
        $duplicates = [new DuplicateBusinessIdentifier('VAT number', 'FR12345678901', 'Holder')];

        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->expects($this->never())->method('findDefaultBillingCountryId');

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->once())
            ->method('findUsedInDefaultBillingCountry')
            ->with($identifiers, self::SUBMITTED_COUNTRY_ID, self::EDITED_BUSINESS_ENTITY_ID, [self::SHOP_ID])
            ->willReturn($duplicates);

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $this->buildShopContext(false));

        $this->assertSame(
            $duplicates,
            $handler->handle(new GetDuplicateBusinessIdentifiers($identifiers, self::SUBMITTED_COUNTRY_ID, self::EDITED_BUSINESS_ENTITY_ID))
        );
    }

    public function testWithoutAnyCountryNothingIsLookedUp(): void
    {
        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->method('findDefaultBillingCountryId')->willReturn(null);

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->never())->method('findUsedInDefaultBillingCountry');

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $this->buildShopContext(false));

        $this->assertSame(
            [],
            $handler->handle(new GetDuplicateBusinessIdentifiers(
                [new BusinessEntityIdentifierData(4, 'FR12345678901')],
                null,
                self::EDITED_BUSINESS_ENTITY_ID
            ))
        );
    }

    public function testAllShopsContextLooksAcrossEveryShop(): void
    {
        $identifiers = [new BusinessEntityIdentifierData(4, 'FR12345678901')];

        $addressRepository = $this->createMock(BusinessEntityAddressRepository::class);
        $addressRepository->expects($this->once())
            ->method('findDefaultBillingCountryId')
            ->with(self::EDITED_BUSINESS_ENTITY_ID, null)
            ->willReturn(self::STORED_COUNTRY_ID);

        $identifierRepository = $this->createMock(BusinessEntityIdentifierRepository::class);
        $identifierRepository->expects($this->once())
            ->method('findUsedInDefaultBillingCountry')
            ->with($identifiers, self::STORED_COUNTRY_ID, self::EDITED_BUSINESS_ENTITY_ID, null)
            ->willReturn([]);

        $handler = new GetDuplicateBusinessIdentifiersHandler($identifierRepository, $addressRepository, $this->buildShopContext(true));
        $handler->handle(new GetDuplicateBusinessIdentifiers($identifiers, null, self::EDITED_BUSINESS_ENTITY_ID));
    }

    private function buildShopContext(bool $allShops): ShopContext
    {
        $shopContext = $this->createMock(ShopContext::class);
        $shopContext->method('isAllShopContext')->willReturn($allShops);
        $shopContext->method('getAssociatedShopIds')->willReturn([self::SHOP_ID]);

        return $shopContext;
    }
}

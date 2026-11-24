<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Form\ChoiceProvider;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\BusinessIdentifierChoiceProvider;
use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\ZoneByIdChoiceProvider;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * AC2: the Business ID selector is grouped by region.
 */
class BusinessIdentifierChoiceProviderTest extends TestCase
{
    private const EUROPE_ZONE_ID = 1;
    private const NORTH_AMERICA_ZONE_ID = 2;

    public function testItGroupsTheIdentifiersByTheirZone(): void
    {
        $choices = $this->buildProvider([
            $this->buildBusinessIdentifier(11, 'SIRET', self::EUROPE_ZONE_ID),
            $this->buildBusinessIdentifier(12, 'EIN', self::NORTH_AMERICA_ZONE_ID),
            $this->buildBusinessIdentifier(13, 'SIREN', self::EUROPE_ZONE_ID),
        ])->getChoices();

        $this->assertSame(
            [
                'Europe' => ['SIRET' => 11, 'SIREN' => 13],
                'North America' => ['EIN' => 12],
            ],
            $choices
        );
    }

    /**
     * A type with no zone applies everywhere, and that group leads the list rather than sitting
     * between two region names.
     */
    public function testItGroupsZonelessIdentifiersAsInternationalAndPutsThemFirst(): void
    {
        $choices = $this->buildProvider([
            $this->buildBusinessIdentifier(11, 'SIRET', self::EUROPE_ZONE_ID),
            $this->buildBusinessIdentifier(4, 'VAT number', null),
        ])->getChoices();

        $this->assertSame(['International', 'Europe'], array_keys($choices));
        $this->assertSame(['VAT number' => 4], $choices['International']);
    }

    /**
     * The install seed resolves an empty zone to 0, which is no zone at all.
     */
    public function testItTreatsAZoneIdOfZeroAsInternational(): void
    {
        $choices = $this->buildProvider([
            $this->buildBusinessIdentifier(4, 'DUNS', 0),
        ])->getChoices();

        $this->assertSame(['International' => ['DUNS' => 4]], $choices);
    }

    public function testItFallsBackToInternationalWhenTheZoneIsUnknown(): void
    {
        $choices = $this->buildProvider([
            $this->buildBusinessIdentifier(4, 'Orphan', 999),
        ])->getChoices();

        $this->assertSame(['International' => ['Orphan' => 4]], $choices);
    }

    public function testItSortsTheRegionGroupsAlphabetically(): void
    {
        $choices = $this->buildProvider([
            $this->buildBusinessIdentifier(12, 'EIN', self::NORTH_AMERICA_ZONE_ID),
            $this->buildBusinessIdentifier(11, 'SIRET', self::EUROPE_ZONE_ID),
        ])->getChoices();

        $this->assertSame(['Europe', 'North America'], array_keys($choices));
    }

    public function testItReturnsNoChoiceWhenNoIdentifierIsDefined(): void
    {
        $this->assertSame([], $this->buildProvider([])->getChoices());
    }

    /**
     * @param array<BusinessIdentifier> $businessIdentifiers
     */
    private function buildProvider(array $businessIdentifiers): BusinessIdentifierChoiceProvider
    {
        $repository = $this->createMock(BusinessIdentifierRepository::class);
        $repository->method('findAllNotDeleted')->willReturn($businessIdentifiers);

        $zoneByIdChoiceProvider = $this->createMock(ZoneByIdChoiceProvider::class);
        $zoneByIdChoiceProvider->method('getChoices')->willReturn([
            'Europe' => self::EUROPE_ZONE_ID,
            'North America' => self::NORTH_AMERICA_ZONE_ID,
        ]);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new BusinessIdentifierChoiceProvider($repository, $zoneByIdChoiceProvider, $translator);
    }

    private function buildBusinessIdentifier(int $id, string $label, ?int $zoneId): BusinessIdentifier
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($id);
        $businessIdentifier->method('getLabel')->willReturn($label);
        $businessIdentifier->method('getIdZone')->willReturn($zoneId);

        return $businessIdentifier;
    }
}

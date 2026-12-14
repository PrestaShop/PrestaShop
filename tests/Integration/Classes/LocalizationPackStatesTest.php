<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use AddressFormat;
use Cache;
use Country;
use LocalizationPack;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Resources\DatabaseDump;

class LocalizationPackStatesTest extends KernelTestCase
{
    private const TABLES_TO_RESTORE = ['address_format', 'country', 'state', 'zone', 'zone_shop'];

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
    }

    protected function tearDown(): void
    {
        DatabaseDump::restoreTables(self::TABLES_TO_RESTORE);
        Cache::clean('AddressFormat::getFormatDB*');
        parent::tearDown();
    }

    /**
     * Importing the states of a country turns on "Contains states"; the front office address form only
     * shows the fields of the address format, so State:name has to be added to it (here after the city).
     */
    public function testImportingStatesAddsTheStateFieldToTheAddressFormat(): void
    {
        $spainId = (int) Country::getByIso('ES');
        $this->assertFalse((bool) (new Country($spainId))->contains_states);
        $this->assertStringNotContainsString('State:', $this->getFormat($spainId));

        $this->importStates('ES', 'ES-M', 'Madrid');

        $this->assertTrue((bool) (new Country($spainId))->contains_states);
        $this->assertSame(
            "firstname lastname\ncompany\nvat_number\naddress1\naddress2\npostcode city\nState:name\nCountry:name\nphone",
            $this->getFormat($spainId)
        );
    }

    public function testAFormatThatAlreadyHasAStateFieldIsKept(): void
    {
        $spainId = (int) Country::getByIso('ES');
        $format = "firstname lastname\naddress1\ncity, State:iso_code postcode\nCountry:name";
        $addressFormat = new AddressFormat($spainId);
        $addressFormat->format = $format;
        $addressFormat->update();
        Cache::clean('AddressFormat::getFormatDB' . $spainId);

        $this->importStates('ES', 'ES-M', 'Madrid');

        $this->assertSame($format, $this->getFormat($spainId));
    }

    /**
     * A country whose states were imported while its format was not changed (a failed save, or an import
     * made before this check existed) gets its State field on the next import of its states.
     */
    public function testReimportingExistingStatesAddsAMissingStateField(): void
    {
        $spainId = (int) Country::getByIso('ES');
        $this->importStates('ES', 'ES-M', 'Madrid');
        $addressFormat = new AddressFormat($spainId);
        $addressFormat->format = str_replace("State:name\n", '', $this->getFormat($spainId));
        $addressFormat->update();
        Cache::clean('AddressFormat::getFormatDB' . $spainId);
        $this->assertStringNotContainsString('State:', $this->getFormat($spainId));
        $this->assertTrue((bool) (new Country($spainId))->contains_states);

        $this->importStates('ES', 'ES-M', 'Madrid');

        $this->assertStringContainsString("postcode city\nState:name\nCountry:name", $this->getFormat($spainId));
    }

    private function importStates(string $countryIso, string $stateIso, string $stateName): void
    {
        $xml = simplexml_load_string(sprintf(
            '<localizationPack name="Test" version="1.0"><states><state name="%s" iso_code="%s" country="%s" zone="Europe"/></states></localizationPack>',
            $stateName,
            $stateIso,
            $countryIso
        ));
        $pack = new LocalizationPack();
        $this->assertTrue($pack->loadLocalisationPack($xml, ['states'], true), implode(', ', $pack->getErrors()));
    }

    private function getFormat(int $countryId): string
    {
        return str_replace("\r", '', (string) (new AddressFormat($countryId))->format);
    }
}

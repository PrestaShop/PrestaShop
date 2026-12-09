<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use Context;
use Country;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\AddressForViewing;
use PrestaShopBundle\Entity\Enum\AddressTypeEnum;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressesType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityType;
use State;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Tests\Integration\PrestaShopBundle\Form\AbstractFormTester;

class BusinessEntityTypeTest extends AbstractFormTester
{
    private const ADDRESS_SECTIONS = [
        BusinessEntityType::BILLING_ADDRESS_TYPE => BusinessEntityType::SECTION_BILLING_ADDRESSES,
        BusinessEntityType::SHIPPING_ADDRESS_TYPE => BusinessEntityType::SECTION_SHIPPING_ADDRESSES,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get('request_stack')->push($request);
    }

    /**
     * @dataProvider getAddressCollections
     *
     * @param list<array<string, int>> $billingAddresses
     */
    public function testANewAddressOfAnEditedEntityIsBlankAndPreselectsTheContextCountry(
        string $addressCollection,
        array $billingAddresses
    ): void {
        $form = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_TYPE => $billingAddresses,
            BusinessEntityType::SHIPPING_ADDRESS_TYPE => [
                [BusinessEntityAddressType::FIELD_ADDRESS_ID => 6],
            ],
            BusinessEntityType::SHOP_ID => 1,
        ]);

        /** @var FormInterface $prototype */
        $prototype = $this->getAddresses($form, $addressCollection)->getConfig()->getAttribute('prototype');

        $this->assertFalse($prototype->has(BusinessEntityAddressType::FIELD_ADDRESS_ID));
        $this->assertSame(
            (int) Context::getContext()->country->id,
            $prototype->get(BusinessEntityAddressType::FIELD_COUNTRY_ID)->getData()
        );
    }

    /**
     * @return iterable<array{string, list<array<string, int>>}>
     */
    public static function getAddressCollections(): iterable
    {
        $oneBillingAddress = [[BusinessEntityAddressType::FIELD_ADDRESS_ID => 4]];
        $twoBillingAddresses = [...$oneBillingAddress, [BusinessEntityAddressType::FIELD_ADDRESS_ID => 5]];

        yield 'billing, one billing address' => [BusinessEntityType::BILLING_ADDRESS_TYPE, $oneBillingAddress];
        yield 'shipping, one billing address' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, $oneBillingAddress];
        yield 'billing, two billing addresses' => [BusinessEntityType::BILLING_ADDRESS_TYPE, $twoBillingAddresses];
        yield 'shipping, two billing addresses' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, $twoBillingAddresses];
    }

    /**
     * @dataProvider provideForeignPostcodes
     */
    public function testThePostcodeFollowsTheFormatOfTheAddressCountry(string $addressCollection, string $postcode, bool $isAccepted): void
    {
        $postcodeErrors = $this->submitNewAddress($addressCollection, [
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) Country::getByIso('NL'),
            BusinessEntityAddressType::FIELD_POSTCODE => $postcode,
        ])->get(BusinessEntityAddressType::FIELD_POSTCODE)->getErrors();

        $this->assertCount($isAccepted ? 0 : 1, $postcodeErrors);
    }

    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function provideForeignPostcodes(): iterable
    {
        yield 'billing, Dutch postcode' => [BusinessEntityType::BILLING_ADDRESS_TYPE, '1012 AB', true];
        yield 'billing, French postcode' => [BusinessEntityType::BILLING_ADDRESS_TYPE, '75001', false];
        yield 'shipping, Dutch postcode' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, '1012 AB', true];
        yield 'shipping, French postcode' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, '75001', false];
    }

    /**
     * @dataProvider provideStates
     */
    public function testTheStateBelongsToTheAddressCountry(string $addressCollection, string $countryIso, string $stateIso, bool $isAccepted): void
    {
        $stateErrors = $this->submitNewAddress($addressCollection, [
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) Country::getByIso($countryIso),
            BusinessEntityAddressType::FIELD_STATE_ID => '' === $stateIso ? '' : (string) State::getIdByIso($stateIso),
        ])->get(BusinessEntityAddressType::FIELD_STATE_ID)->getErrors();

        $this->assertSame($isAccepted, 0 === count($stateErrors));
    }

    /**
     * @return iterable<array{string, string, string, bool}>
     */
    public static function provideStates(): iterable
    {
        yield 'billing, American state in the United States' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'US', 'NY', true];
        yield 'billing, United States without state' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'US', '', false];
        yield 'billing, American state in Italy' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'IT', 'NY', false];
        yield 'shipping, American state in the United States' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, 'US', 'NY', true];
    }

    /**
     * @dataProvider provideUnknownCountries
     */
    public function testAnUnknownCountryIsRefusedWithoutFailing(string $countryId): void
    {
        $address = $this->submitNewAddress(BusinessEntityType::BILLING_ADDRESS_TYPE, [
            BusinessEntityAddressType::FIELD_COUNTRY_ID => $countryId,
        ]);

        $this->assertCount(1, $address->get(BusinessEntityAddressType::FIELD_COUNTRY_ID)->getErrors());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideUnknownCountries(): iterable
    {
        yield 'country that does not exist' => ['999999'];
        yield 'negative id' => ['-1'];
        yield 'not a number' => ['abc'];
    }

    /**
     * @dataProvider provideIdentificationNumbers
     */
    public function testTheIdentificationNumberIsRequiredWhenTheAddressCountryNeedsIt(string $addressCollection, string $countryIso, string $dni, bool $isAccepted): void
    {
        $dniErrors = $this->submitNewAddress($addressCollection, [
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) Country::getByIso($countryIso),
            BusinessEntityAddressType::FIELD_DNI => $dni,
        ])->get(BusinessEntityAddressType::FIELD_DNI)->getErrors();

        $this->assertCount($isAccepted ? 0 : 1, $dniErrors);
    }

    /**
     * @return iterable<array{string, string, string, bool}>
     */
    public static function provideIdentificationNumbers(): iterable
    {
        yield 'billing, Spain without number' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'ES', '', false];
        yield 'billing, Spain with a number' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'ES', '12345678A', true];
        yield 'billing, France without number' => [BusinessEntityType::BILLING_ADDRESS_TYPE, 'FR', '', true];
        yield 'shipping, Spain without number' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, 'ES', '', false];
        yield 'shipping, Spain with a number' => [BusinessEntityType::SHIPPING_ADDRESS_TYPE, 'ES', '12345678A', true];
    }

    /**
     * @dataProvider provideIdentificationNumberFormats
     */
    public function testAnIdentificationNumberTheAddressCannotStoreIsRefused(string $dni, bool $isAccepted): void
    {
        $dniErrors = $this->submitNewAddress(BusinessEntityType::BILLING_ADDRESS_TYPE, [
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) Country::getByIso('ES'),
            BusinessEntityAddressType::FIELD_DNI => $dni,
        ])->get(BusinessEntityAddressType::FIELD_DNI)->getErrors();

        $this->assertSame($isAccepted, 0 === count($dniErrors));
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function provideIdentificationNumberFormats(): iterable
    {
        yield '16 characters' => ['1234567890123456', true];
        yield '17 characters' => ['12345678901234567', false];
        yield 'forbidden character' => ['1234_5678', false];
    }

    /**
     * @dataProvider provideAddressLines
     */
    public function testAnAddressLineCannotBeLongerThanTheStoredOne(string $field, int $length, bool $isAccepted): void
    {
        $lineErrors = $this->submitNewAddress(BusinessEntityType::BILLING_ADDRESS_TYPE, [$field => str_repeat('a', $length)])
            ->get($field)
            ->getErrors();

        $this->assertCount($isAccepted ? 0 : 1, $lineErrors);
    }

    /**
     * @return iterable<array{string, int, bool}>
     */
    public static function provideAddressLines(): iterable
    {
        yield 'address, 128 characters' => [BusinessEntityAddressType::FIELD_ADDRESS_1, 128, true];
        yield 'address, 129 characters' => [BusinessEntityAddressType::FIELD_ADDRESS_1, 129, false];
        yield 'address (2), 128 characters' => [BusinessEntityAddressType::FIELD_ADDRESS_2, 128, true];
        yield 'address (2), 129 characters' => [BusinessEntityAddressType::FIELD_ADDRESS_2, 129, false];
    }

    /**
     * @dataProvider provideListedBillingAddresses
     *
     * @param list<array<string, int>> $billingAddresses
     * @param list<int> $mirroredAddressIds
     */
    public function testTheLinkedAddressesFillTheirCardsAndTheSharedOnesAreMirroredInTheShippingList(
        array $billingAddresses,
        array $mirroredAddressIds
    ): void {
        $headquarters = new AddressForViewing(4, 'Headquarters', 'Paris', AddressTypeEnum::BOTH, true, 8);
        $warehouse = new AddressForViewing(5, 'Warehouse', 'Lyon', AddressTypeEnum::BOTH, false, 8);
        $depot = new AddressForViewing(6, 'Depot', 'Lille', AddressTypeEnum::DELIVERY, false, 8);

        $view = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_TYPE => $billingAddresses,
            BusinessEntityType::SHIPPING_ADDRESS_TYPE => [[BusinessEntityAddressType::FIELD_ADDRESS_ID => 6]],
            BusinessEntityType::SHOP_ID => 1,
        ], [
            BusinessEntityType::OPTION_INVOICE_ADDRESSES => [$headquarters, $warehouse],
            BusinessEntityType::OPTION_DELIVERY_ADDRESSES => [$headquarters, $warehouse, $depot],
        ])->createView();
        $billingView = $view[BusinessEntityType::SECTION_BILLING_ADDRESSES][BusinessEntityType::BILLING_ADDRESS_TYPE];
        $shippingView = $view[BusinessEntityType::SECTION_SHIPPING_ADDRESSES][BusinessEntityType::SHIPPING_ADDRESS_TYPE];

        $this->assertSame($headquarters, $billingView['0']->vars['linked_address']);
        $this->assertSame($depot, $shippingView['0']->vars['linked_address']);
        $this->assertSame(
            $mirroredAddressIds,
            array_map(static fn (AddressForViewing $address): int => $address->getAddressId(), $shippingView->vars['mirrored_addresses'])
        );
    }

    /**
     * @return iterable<array{list<array<string, int>>, list<int>}>
     */
    public static function provideListedBillingAddresses(): iterable
    {
        yield 'shared address listed in billing' => [
            [[BusinessEntityAddressType::FIELD_ADDRESS_ID => 4], [BusinessEntityAddressType::FIELD_ADDRESS_ID => 5]],
            [5],
        ];
        yield 'shared address removed from billing' => [[[BusinessEntityAddressType::FIELD_ADDRESS_ID => 4]], []];
    }

    /**
     * @dataProvider provideShippingSwitchStates
     */
    public function testTheShippingAddressesAreHiddenWhileTheBillingAddressIsUsedForShipping(bool $billingAsShipping): void
    {
        $shippingView = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => $billingAsShipping,
            BusinessEntityType::SHOP_ID => 1,
        ])->createView()[BusinessEntityType::SECTION_SHIPPING_ADDRESSES];

        foreach ([BusinessEntityType::SHIPPING_ADDRESS_TYPE, BusinessEntityAddressesType::FIELD_ADD_ADDRESS] as $field) {
            $this->assertSame($billingAsShipping, str_contains($shippingView[$field]->vars['attr']['class'], 'd-none'));
        }
    }

    /**
     * @return iterable<array{bool}>
     */
    public static function provideShippingSwitchStates(): iterable
    {
        yield 'billing address used for shipping' => [true];
        yield 'own shipping addresses' => [false];
    }

    /**
     * @dataProvider provideDeliveryAddressPreselections
     *
     * @param list<array<string, int>> $billingAddresses
     * @param list<array<string, int>> $shippingAddresses
     */
    public function testTheEditPageKnowsWhetherADefaultDeliveryAddressIsPreselected(
        bool $billingAsShipping,
        array $billingAddresses,
        array $shippingAddresses,
        bool $isPreselected
    ): void {
        $view = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => $billingAsShipping,
            BusinessEntityType::BILLING_ADDRESS_TYPE => $billingAddresses,
            BusinessEntityType::SHIPPING_ADDRESS_TYPE => $shippingAddresses,
            BusinessEntityType::SHOP_ID => 1,
        ])->createView();

        $this->assertSame($isPreselected, $view->vars['default_delivery_address_preselected']);
    }

    /**
     * @return iterable<string, array{bool, list<array<string, int>>, list<array<string, int>>, bool}>
     */
    public static function provideDeliveryAddressPreselections(): iterable
    {
        $address = [[BusinessEntityAddressType::FIELD_ADDRESS_ID => 4]];

        yield 'own shipping addresses listed' => [false, $address, $address, true];
        yield 'no shipping address listed' => [false, $address, [], false];
        yield 'billing address used for shipping' => [true, $address, [], true];
        yield 'billing address used for shipping without billing address' => [true, [], [], false];
        yield 'billing address used for shipping without billing address, shipping address listed' => [true, [], $address, false];
    }

    /**
     * @dataProvider provideNextAddressIndexes
     *
     * @param array<int, array<string, int>> $billingAddresses
     */
    public function testTheNextAddressIndexFollowsTheHighestListedOne(array $billingAddresses, int $nextIndex): void
    {
        $view = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_TYPE => $billingAddresses,
            BusinessEntityType::SHOP_ID => 1,
        ])->createView();

        $this->assertSame(
            $nextIndex,
            $view[BusinessEntityType::SECTION_BILLING_ADDRESSES][BusinessEntityType::BILLING_ADDRESS_TYPE]->vars['next_index']
        );
    }

    /**
     * @return iterable<string, array{array<int, array<string, int>>, int}>
     */
    public static function provideNextAddressIndexes(): iterable
    {
        yield 'no address listed' => [[], 1];
        yield 'an address was removed in between' => [
            [
                1 => [BusinessEntityAddressType::FIELD_ADDRESS_ID => 4],
                3 => [BusinessEntityAddressType::FIELD_ADDRESS_ID => 5],
            ],
            4,
        ];
    }

    public function testANewAddressTakingTheIndexOfARemovedLinkedAddressIsSubmittedAsANewAddress(): void
    {
        $form = $this->getFormFactory()->create(BusinessEntityType::class, [
            BusinessEntityType::BILLING_ADDRESS_TYPE => [
                [BusinessEntityAddressType::FIELD_ADDRESS_ID => 4],
                [BusinessEntityAddressType::FIELD_ADDRESS_ID => 5],
                [BusinessEntityAddressType::FIELD_ADDRESS_ID => 7],
            ],
            BusinessEntityType::SHOP_ID => 1,
        ]);
        $newAddress = [
            BusinessEntityAddressType::FIELD_ALIAS => 'Annex',
            BusinessEntityAddressType::FIELD_ADDRESS_1 => '2 Annex St',
            BusinessEntityAddressType::FIELD_CITY => 'Paris',
            BusinessEntityAddressType::FIELD_POSTCODE => '75002',
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) Country::getByIso('FR'),
        ];

        $form->submit([
            BusinessEntityType::SECTION_BILLING_ADDRESSES => [
                BusinessEntityType::BILLING_ADDRESS_TYPE => [
                    [BusinessEntityAddressType::FIELD_ADDRESS_ID => '4'],
                    [BusinessEntityAddressType::FIELD_ADDRESS_ID => '5'],
                    $newAddress,
                ],
            ],
        ]);
        $submittedAddress = $this->getAddresses($form, BusinessEntityType::BILLING_ADDRESS_TYPE)->get('2');

        $this->assertCount(0, $form->get(BusinessEntityType::SECTION_BILLING_ADDRESSES)->getErrors(true));
        $this->assertArrayNotHasKey(BusinessEntityAddressType::FIELD_ADDRESS_ID, $submittedAddress->getData());
        $this->assertSame('Annex', $submittedAddress->getData()[BusinessEntityAddressType::FIELD_ALIAS]);
    }

    /**
     * @dataProvider provideEmptyBillingLists
     *
     * @param list<string> $expectedMessages
     */
    public function testAnEmptyBillingListIsRefusedInItsSection(bool $isBillingAddressRequired, bool $billingAsShipping, array $expectedMessages): void
    {
        $form = $this->getFormFactory()->create(
            BusinessEntityType::class,
            [BusinessEntityType::SHOP_ID => 1],
            [BusinessEntityType::OPTION_BILLING_ADDRESS_REQUIRED => $isBillingAddressRequired]
        );
        $form->submit([
            BusinessEntityType::SECTION_SHIPPING_ADDRESSES => [
                BusinessEntityType::BILLING_ADDRESS_AS_SHIPPING_ADDRESS => $billingAsShipping ? '1' : '0',
            ],
        ]);

        $errorMessages = array_map(
            static fn (FormError $error): string => $error->getMessage(),
            iterator_to_array($form->get(BusinessEntityType::SECTION_BILLING_ADDRESSES)->getErrors(), false)
        );

        $this->assertSame($expectedMessages, $errorMessages);
    }

    /**
     * @return iterable<string, array{bool, bool, list<string>}>
     */
    public static function provideEmptyBillingLists(): iterable
    {
        $requiredMessage = 'At least one billing address is required.';
        $usedAsShippingMessage = 'At least one billing address is required if you want to use default billing address as shipping address.';

        yield 'creation, billing address used for shipping' => [true, true, [$requiredMessage]];
        yield 'creation, own shipping addresses' => [true, false, [$requiredMessage]];
        yield 'edition, billing address used for shipping' => [false, true, [$usedAsShippingMessage]];
        yield 'edition, own shipping addresses' => [false, false, []];
    }

    /**
     * @param array<string, string> $address
     */
    private function submitNewAddress(string $addressCollection, array $address): FormInterface
    {
        $form = $this->getFormFactory()->create(BusinessEntityType::class, [BusinessEntityType::SHOP_ID => 1]);
        $form->submit([self::ADDRESS_SECTIONS[$addressCollection] => [$addressCollection => [$address]]]);

        return $this->getAddresses($form, $addressCollection)->get('0');
    }

    private function getAddresses(FormInterface $form, string $addressCollection): FormInterface
    {
        return $form->get(self::ADDRESS_SECTIONS[$addressCollection])->get($addressCollection);
    }
}

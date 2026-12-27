<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PHPUnit\Framework\Attributes\DataProvider;
use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\BusinessIdentifierChoiceProvider;
use PrestaShop\PrestaShop\Adapter\Form\ChoiceProvider\ZoneByIdChoiceProvider;
use PrestaShop\PrestaShop\Core\ConstraintValidator\CleanHtmlValidator;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShopBundle\Entity\B2B\BusinessIdentifier;
use PrestaShopBundle\Entity\Repository\BusinessIdentifierRepository;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityGeneralInformationType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityIdentifiersType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityIdentifierType;
use PrestaShopBundle\Form\Extension\FormThemeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRendererInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class BusinessEntityIdentifiersTypeTest extends TypeTestCase
{
    private const VAT_ID = 4;
    private const SIRET_ID = 11;
    private const SOFT_DELETED_ID = 99;

    private const NO_ZONE_ID = 0;
    private const EUROPE_ZONE_ID = 1;

    private bool $translationShowsDomain = false;

    protected function getExtensions(): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            fn (string $id, array $parameters = [], ?string $domain = null): string => $this->translationShowsDomain ? $id . '@' . $domain : $id
        );

        $softDeletedType = $this->createMock(BusinessIdentifier::class);
        $softDeletedType->method('getLabel')->willReturn('Retired type');
        $businessIdentifierRepository = $this->createMock(BusinessIdentifierRepository::class);
        $businessIdentifierRepository->method('findAllNotDeleted')->willReturn([
            $this->buildBusinessIdentifier(self::VAT_ID, 'VAT number', self::NO_ZONE_ID),
            $this->buildBusinessIdentifier(self::SIRET_ID, 'SIRET', self::EUROPE_ZONE_ID),
        ]);
        $businessIdentifierRepository->method('find')->willReturnCallback(
            static fn (mixed $id): ?BusinessIdentifier => self::SOFT_DELETED_ID === $id ? $softDeletedType : null
        );

        $zoneByIdChoiceProvider = $this->createMock(ZoneByIdChoiceProvider::class);
        $zoneByIdChoiceProvider->method('getChoices')->willReturn(['Europe' => self::EUROPE_ZONE_ID]);

        $businessIdentifierChoiceProvider = new BusinessIdentifierChoiceProvider(
            $businessIdentifierRepository,
            $zoneByIdChoiceProvider,
            $translator
        );

        return [
            new PreloadedExtension([
                new BusinessEntityIdentifiersType(
                    $translator,
                    [],
                    $businessIdentifierChoiceProvider,
                    $businessIdentifierRepository,
                    $this->createMock(RouterInterface::class)
                ),
                new BusinessEntityIdentifierType($translator, []),
            ], []),
            new ValidatorExtension(
                Validation::createValidatorBuilder()
                    ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                        CleanHtmlValidator::class => new CleanHtmlValidator(false),
                    ]))
                    ->getValidator()
            ),
        ];
    }

    protected function getTypeExtensions(): array
    {
        return [new FormThemeExtension($this->createMock(FormRendererInterface::class))];
    }

    public function testItLabelsARowWhoseTypeIsNoLongerSelectable(): void
    {
        $form = $this->buildForm();
        $form->setData([
            BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => self::SOFT_DELETED_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'X-1'],
            ],
        ]);

        $rows = $form->createView()[BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS][BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS];

        $this->assertSame('Retired type', $rows['0']->vars['type_label']);
    }

    public function testTheNextRowIndexFollowsTheHighestRowKey(): void
    {
        $form = $this->buildForm();
        $form->setData([
            BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                1 => [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
                3 => [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => self::SIRET_ID, BusinessEntityIdentifierType::FIELD_VALUE => '12345678900012'],
            ],
        ]);

        $collection = $form->createView()[BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS][BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS];

        $this->assertSame(4, $collection->vars['next_index']);
    }

    public function testTheNextRowIndexSurvivesANonNumericRowKey(): void
    {
        $form = $this->submit([
            2 => [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
            'abc' => [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::SIRET_ID, BusinessEntityIdentifierType::FIELD_VALUE => '12345678900012'],
        ]);

        $collection = $form->createView()[BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS][BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS];

        $this->assertSame(3, $collection->vars['next_index']);
    }

    #[DataProvider('provideInvalidTypeIds')]
    public function testItRejectsAnInvalidTypeId(string $typeId): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => $typeId, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(['This field is invalid.'], $this->errorMessages($this->identifiersField($form)->get('0')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidTypeIds(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'not a number' => ['abc'];
    }

    public function testItRejectsHtmlInAValue(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => '<script>alert(1)</script>'],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $this->identifiersField($form)->get('0')->get(BusinessEntityIdentifierType::FIELD_VALUE)->getErrors());
    }

    public function testItAcceptsAValueExactlyAtTheColumnLength(): void
    {
        $form = $this->submit([
            [
                BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID,
                BusinessEntityIdentifierType::FIELD_VALUE => str_repeat('A', BusinessEntityIdentifierData::MAX_VALUE_LENGTH),
            ],
        ]);

        $this->assertTrue($form->isValid());
    }

    public function testItRejectsAValueLongerThanTheColumn(): void
    {
        $form = $this->submit([
            [
                BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID,
                BusinessEntityIdentifierType::FIELD_VALUE => str_repeat('A', BusinessEntityIdentifierData::MAX_VALUE_LENGTH + 1),
            ],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $this->identifiersField($form)->get('0')->get(BusinessEntityIdentifierType::FIELD_VALUE)->getErrors());
    }

    public function testItLabelsEachStoredRowWithItsTypeName(): void
    {
        $form = $this->buildForm();
        $form->setData([
            BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => [
                [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => self::SIRET_ID, BusinessEntityIdentifierType::FIELD_VALUE => '12345678900012'],
                [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
            ],
        ]);

        $rows = $form->createView()[BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS][BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS];

        $this->assertSame('SIRET', $rows['0']->vars['type_label']);
        $this->assertSame('VAT number', $rows['1']->vars['type_label']);
    }

    public function testItAcceptsASingleIdentifier(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
        ]);

        $this->assertTrue($form->isValid());
    }

    public function testItRejectsASubmissionWithoutAnyIdentifier(): void
    {
        $form = $this->submit([]);

        $this->assertFalse($form->isValid());
        $this->assertSame(
            ['You must add at least one business ID.'],
            $this->errorMessages($this->identifiersField($form))
        );
    }

    public function testItAcceptsTwoDifferentIdentifierTypes(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::SIRET_ID, BusinessEntityIdentifierType::FIELD_VALUE => '12345678900012'],
        ]);

        $this->assertTrue($form->isValid());
    }

    public function testItRejectsTheSameIdentifierTypeTwice(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => 'FR10987654321'],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(
            ['A business ID cannot be added twice.'],
            $this->errorMessages($this->identifiersField($form)->get('1'))
        );
    }

    public function testTwoRowsWithoutATypeAreNotReportedAsTheSameType(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '', BusinessEntityIdentifierType::FIELD_VALUE => 'FR12345678901'],
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => '', BusinessEntityIdentifierType::FIELD_VALUE => '12345678900012'],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(['This field is invalid.'], $this->errorMessages($this->identifiersField($form)->get('1')));
    }

    public function testItRejectsAnIdentifierWithoutAValue(): void
    {
        $form = $this->submit([
            [BusinessEntityIdentifierType::FIELD_BUSINESS_IDENTIFIER_ID => (string) self::VAT_ID, BusinessEntityIdentifierType::FIELD_VALUE => ''],
        ]);

        $this->assertFalse($form->isValid());
        $this->assertSame(
            ['This field cannot be empty.'],
            $this->errorMessages($this->identifiersField($form)->get('0')->get(BusinessEntityIdentifierType::FIELD_VALUE))
        );
    }

    public function testTheWordingIsTranslatedInTheCustomersDomains(): void
    {
        $this->translationShowsDomain = true;
        $section = $this->buildForm()->get(BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS);
        $collectionConfig = $section->get(BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS)->getConfig();
        $selectorConfig = $section->get(BusinessEntityGeneralInformationType::FIELD_IDENTIFIER_SELECTOR)->getConfig();

        $this->assertSame('Business ID@Admin.Orderscustomers.Feature', $collectionConfig->getOption('label'));
        $this->assertSame('Business ID(s) already in use@Admin.Orderscustomers.Feature', $collectionConfig->getOption('attr')['data-modal-title']);
        $this->assertSame(
            '%identifier% %value% is already used by %business_entity% in the same country.@Admin.Orderscustomers.Notification',
            $collectionConfig->getOption('attr')['data-modal-line']
        );
        $this->assertSame('Business ID@Admin.Orderscustomers.Feature', $selectorConfig->getOption('attr')['aria-label']);
        $this->assertSame(
            'Add business ID@Admin.Orderscustomers.Feature',
            $section->get(BusinessEntityGeneralInformationType::FIELD_ADD_IDENTIFIER)->getConfig()->getOption('label')
        );
    }

    public function testTheSelectorIsNotMapped(): void
    {
        $section = $this->buildForm()->get(BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS);

        $this->assertFalse(
            $section->get(BusinessEntityGeneralInformationType::FIELD_IDENTIFIER_SELECTOR)->getConfig()->getMapped()
        );
    }

    private function buildForm(): FormInterface
    {
        return $this->factory
            ->create(FormType::class)
            ->add(BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS, BusinessEntityIdentifiersType::class);
    }

    /**
     * @param array<int|string, array<string, string>> $identifiers
     */
    private function submit(array $identifiers): FormInterface
    {
        $form = $this->buildForm();
        $form->submit([
            BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS => [
                BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS => $identifiers,
            ],
        ]);

        return $form;
    }

    private function identifiersField(FormInterface $form): FormInterface
    {
        return $form
            ->get(BusinessEntityGeneralInformationType::SECTION_IDENTIFIERS)
            ->get(BusinessEntityGeneralInformationType::FIELD_IDENTIFIERS);
    }

    /**
     * @return array<string>
     */
    private function errorMessages(FormInterface $field): array
    {
        $messages = [];
        foreach ($field->getErrors() as $error) {
            $messages[] = $error->getMessage();
        }

        return $messages;
    }

    private function buildBusinessIdentifier(int $id, string $label, int $zoneId): BusinessIdentifier
    {
        $businessIdentifier = $this->createMock(BusinessIdentifier::class);
        $businessIdentifier->method('getId')->willReturn($id);
        $businessIdentifier->method('getLabel')->willReturn($label);
        $businessIdentifier->method('getIdZone')->willReturn($zoneId);

        return $businessIdentifier;
    }
}

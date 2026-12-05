<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\AddressZipCode;
use PrestaShop\PrestaShop\Core\Form\ConfigurableFormChoiceProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceAttributeProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Type\CountryChoiceType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class BusinessEntityAddressTypeTest extends TypeTestCase
{
    public const DEFAULT_COUNTRY_ID = 8;
    public const OTHER_COUNTRY_ID = 17;

    protected function getExtensions(): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $states = $this->createMock(ConfigurableFormChoiceProviderInterface::class);
        $states->method('getChoices')->willReturn([]);

        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturn('/states');

        $countries = new class() implements FormChoiceProviderInterface, FormChoiceAttributeProviderInterface {
            public function getChoices()
            {
                return ['France' => BusinessEntityAddressTypeTest::DEFAULT_COUNTRY_ID, 'United Kingdom' => BusinessEntityAddressTypeTest::OTHER_COUNTRY_ID];
            }

            public function getChoicesAttributes()
            {
                return [];
            }
        };

        return [
            new PreloadedExtension([
                new BusinessEntityAddressType($translator, [], $states, self::DEFAULT_COUNTRY_ID, $router),
                new CountryChoiceType($countries, $translator),
            ], []),
            // Only the constraints given to the fields are checked here, not their validation (the PrestaShop
            // validators need services): those that can't be built without them do nothing.
            new ValidatorExtension(Validation::createValidatorBuilder()
                ->setConstraintValidatorFactory(new class() extends ConstraintValidatorFactory {
                    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
                    {
                        try {
                            return parent::getInstance($constraint);
                        } catch (Throwable) {
                            return new class() extends ConstraintValidator {
                                public function validate($value, Constraint $constraint): void
                                {
                                }
                            };
                        }
                    }
                })
                ->getValidator()),
        ];
    }

    public function testTheZipCodeIsCheckedAgainstTheSubmittedCountry(): void
    {
        $form = $this->factory->create(BusinessEntityAddressType::class);
        $form->submit([
            BusinessEntityAddressType::FIELD_COUNTRY_ID => (string) self::OTHER_COUNTRY_ID,
            BusinessEntityAddressType::FIELD_POSTCODE => 'SW1A 1AA',
        ], false);

        $this->assertSame(self::OTHER_COUNTRY_ID, $this->getZipCodeCountryId($form));
    }

    public function testTheZipCodeIsCheckedAgainstTheCountryOfAnExistingAddress(): void
    {
        // An address of the collection gets its data after it is built, as when an entity is edited
        $form = $this->factory->create(BusinessEntityAddressType::class);
        $form->setData([BusinessEntityAddressType::FIELD_COUNTRY_ID => self::OTHER_COUNTRY_ID]);

        $this->assertSame(self::OTHER_COUNTRY_ID, $this->getZipCodeCountryId($form));
    }

    public function testWithoutACountryTheShopCountryIsUsed(): void
    {
        $form = $this->factory->create(BusinessEntityAddressType::class);
        $form->submit([BusinessEntityAddressType::FIELD_POSTCODE => '75001'], false);

        $this->assertSame(self::DEFAULT_COUNTRY_ID, $this->getZipCodeCountryId($form));
    }

    private function getZipCodeCountryId(FormInterface $form): ?int
    {
        foreach ($form->get(BusinessEntityAddressType::FIELD_POSTCODE)->getConfig()->getOption('constraints') as $constraint) {
            if ($constraint instanceof AddressZipCode) {
                return (int) $constraint->id_country;
            }
        }

        return null;
    }
}

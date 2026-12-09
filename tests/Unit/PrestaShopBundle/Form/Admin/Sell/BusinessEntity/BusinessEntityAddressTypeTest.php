<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Sell\BusinessEntity;

use PrestaShop\PrestaShop\Adapter\Country\Repository\CountryRepositoryInterface;
use PrestaShop\PrestaShop\Core\Form\ConfigurableFormChoiceProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceAttributeProviderInterface;
use PrestaShop\PrestaShop\Core\Form\FormChoiceProviderInterface;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityAddressType;
use PrestaShopBundle\Form\Admin\Type\CountryChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

class BusinessEntityAddressTypeTest extends TypeTestCase
{
    public const CONTEXT_COUNTRY_ID = 8;

    protected function getExtensions(): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturn('/states');

        $countryChoiceProvider = new class() implements FormChoiceProviderInterface, FormChoiceAttributeProviderInterface {
            public function getChoices(): array
            {
                return ['France' => BusinessEntityAddressTypeTest::CONTEXT_COUNTRY_ID];
            }

            public function getChoicesAttributes(): array
            {
                return [];
            }
        };

        return [
            new PreloadedExtension([
                new BusinessEntityAddressType(
                    $translator,
                    [],
                    $this->createMock(ConfigurableFormChoiceProviderInterface::class),
                    self::CONTEXT_COUNTRY_ID,
                    $router,
                    $this->createMock(CountryRepositoryInterface::class)
                ),
                new CountryChoiceType($countryChoiceProvider, $translator),
            ], []),
            new ValidatorExtension(Validation::createValidator()),
        ];
    }

    public function testALinkedAddressOnlyCarriesItsId(): void
    {
        $form = $this->buildCollection();
        $form->setData([[BusinessEntityAddressType::FIELD_ADDRESS_ID => 9]]);

        $this->assertSame([BusinessEntityAddressType::FIELD_ADDRESS_ID], array_keys($form->get('0')->all()));
        $this->assertInstanceOf(HiddenType::class, $form->get('0')->get(BusinessEntityAddressType::FIELD_ADDRESS_ID)->getConfig()->getType()->getInnerType());
    }

    public function testANewAddressCarriesTheAddressFieldsAndNoId(): void
    {
        $form = $this->buildCollection();
        $form->setData([[BusinessEntityAddressType::FIELD_ADDRESS_ID => 9], []]);

        $this->assertTrue($form->get('1')->has(BusinessEntityAddressType::FIELD_ALIAS));
        $this->assertTrue($form->get('1')->has(BusinessEntityAddressType::FIELD_STATE_ID));
        $this->assertFalse($form->get('1')->has(BusinessEntityAddressType::FIELD_ADDRESS_ID));
    }

    public function testASubmittedLinkedAddressKeepsItsIdAndAcceptsNoAddressField(): void
    {
        $form = $this->buildCollection();
        $form->setData([[BusinessEntityAddressType::FIELD_ADDRESS_ID => 9]]);
        $form->submit([[BusinessEntityAddressType::FIELD_ADDRESS_ID => '9', BusinessEntityAddressType::FIELD_ALIAS => 'Forged']]);

        $this->assertSame([[BusinessEntityAddressType::FIELD_ADDRESS_ID => '9']], $form->getData());
        $this->assertFalse($form->isValid());
    }

    private function buildCollection(): FormInterface
    {
        return $this->factory->create(CollectionType::class, null, [
            'entry_type' => BusinessEntityAddressType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'prototype_data' => [BusinessEntityAddressType::FIELD_COUNTRY_ID => self::CONTEXT_COUNTRY_ID],
        ]);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Sell\Order;

use Locale;
use PrestaShop\PrestaShop\Core\Domain\Order\QueryResult\OrderProductForViewing;
use PrestaShopBundle\Form\Admin\Sell\Order\CancelProductType;
use PrestaShopBundle\Form\Extension\UnitTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class CancelProductTypeTest extends TypeTestCase
{
    private const ORDER_DETAIL_ID = 7;

    private string $defaultLocale;

    protected function setUp(): void
    {
        $this->defaultLocale = Locale::getDefault();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        Locale::setDefault($this->defaultLocale);
        parent::tearDown();
    }

    protected function getExtensions(): array
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return [
            new PreloadedExtension(
                [new CancelProductType($translator, [])],
                [
                    NumberType::class => [new UnitTypeExtension()],
                    IntegerType::class => [new UnitTypeExtension()],
                ]
            ),
        ];
    }

    /**
     * @dataProvider provideAmounts
     */
    public function testAmountsAcceptTheCommaAndTheDotAsDecimalSeparator(string $locale, string $typed, string $expected): void
    {
        Locale::setDefault($locale);
        $form = $this->submitRefund($typed);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(true));
        $this->assertSame($expected, $form->get('amount_' . self::ORDER_DETAIL_ID)->getData());
        $this->assertSame($expected, $form->get('shipping_amount')->getData());
    }

    public static function provideAmounts(): iterable
    {
        yield 'comma locale, typed with a comma' => ['fr', '3,90', '3.90'];
        yield 'comma locale, written by the page with a dot' => ['fr', '3.9', '3.90'];
        yield 'dot locale' => ['en', '3.90', '3.90'];
        yield 'whole number' => ['fr', '12', '12.00'];
    }

    public function testAnInvalidAmountIsReportedOnItsField(): void
    {
        Locale::setDefault('fr');
        $form = $this->submitRefund('abc');

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $form->get('amount_' . self::ORDER_DETAIL_ID)->getErrors());
        $this->assertSame(
            'The "shipping" field must be a valid number',
            $form->get('shipping_amount')->getErrors()->current()->getMessage()
        );
    }

    private function submitRefund(string $amount): FormInterface
    {
        $product = $this->createMock(OrderProductForViewing::class);
        $product->method('getOrderDetailId')->willReturn(self::ORDER_DETAIL_ID);
        $product->method('getQuantity')->willReturn(2);
        $product->method('getQuantityRefundable')->willReturn(2);
        $product->method('getTotalPrice')->willReturn('20.00');

        $form = $this->factory->create(CancelProductType::class, [
            'products' => [$product],
            'taxMethod' => 'tax incl.',
            'precision' => 2,
        ]);
        $form->submit([
            'selected_' . self::ORDER_DETAIL_ID => '1',
            'quantity_' . self::ORDER_DETAIL_ID => '1',
            'amount_' . self::ORDER_DETAIL_ID => $amount,
            'shipping_amount' => $amount,
        ], false);

        return $form;
    }
}

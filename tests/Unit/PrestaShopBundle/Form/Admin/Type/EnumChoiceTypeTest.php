<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\Admin\Type;

use PrestaShopBundle\Form\Admin\Type\EnumChoiceType;
use Symfony\Component\Form\Test\TypeTestCase;

class EnumChoiceTypeTest extends TypeTestCase
{
    public function testEnumInputIsTheDefault(): void
    {
        $form = $this->factory->create(EnumChoiceType::class, TestEnum::A, ['class' => TestEnum::class]);
        $this->assertSame('a', $form->getViewData());

        $form->submit('b');

        $this->assertTrue($form->isSynchronized());
        $this->assertSame(TestEnum::B, $form->getData());
    }

    public function testValueInput(): void
    {
        $form = $this->factory->create(EnumChoiceType::class, 'a', [
            'class' => TestEnum::class,
            'input' => 'value',
        ]);
        $this->assertSame(TestEnum::A, $form->getNormData());
        $this->assertSame('a', $form->getViewData());

        $form->submit('b');

        $this->assertTrue($form->isSynchronized());
        $this->assertSame(TestEnum::B, $form->getNormData());
        $this->assertSame('b', $form->getData());
    }
}

enum TestEnum: string
{
    case A = 'a';
    case B = 'b';
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Form\ChoiceProvider;

use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Form\ChoiceProvider\ProductGridTypeChoiceProvider;

final class ProductGridTypeChoiceProviderTest extends ChoiceProviderTestCase
{
    public function testItProvidesEveryProductType(): void
    {
        $choiceProvider = new ProductGridTypeChoiceProvider($this->mockTranslator());

        $this->assertSame(
            [
                'Standard product' => ProductType::TYPE_STANDARD,
                'Product with combinations' => ProductType::TYPE_COMBINATIONS,
                'Pack of products' => ProductType::TYPE_PACK,
                'Virtual product' => ProductType::TYPE_VIRTUAL,
            ],
            $choiceProvider->getChoices()
        );
    }
}

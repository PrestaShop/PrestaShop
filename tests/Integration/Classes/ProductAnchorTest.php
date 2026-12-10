<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use AttributeGroup;
use Combination;
use Configuration;
use PHPUnit\Framework\TestCase;
use Product;
use ProductAttribute;
use Tests\Integration\Utility\ContextMockerTrait;

class ProductAnchorTest extends TestCase
{
    use ContextMockerTrait;

    private ?Product $product = null;
    private ?ProductAttribute $attribute = null;
    private ?AttributeGroup $attributeGroup = null;
    private int $combinationId;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockContext();

        $idLang = (int) self::getMockedContext()->language->id;
        $this->attributeGroup = new AttributeGroup();
        $this->attributeGroup->name = [$idLang => 'Shirt color'];
        $this->attributeGroup->public_name = [$idLang => 'Color'];
        $this->attributeGroup->group_type = 'select';
        self::assertTrue($this->attributeGroup->add());

        $this->attribute = new ProductAttribute();
        $this->attribute->id_attribute_group = (int) $this->attributeGroup->id;
        $this->attribute->name = [$idLang => 'Red'];
        self::assertTrue($this->attribute->add());

        $this->product = new Product(null, false, $idLang);
        $this->product->name = 'Product anchor test';
        $this->product->link_rewrite = 'product-anchor-test';
        $this->product->price = 10;
        self::assertTrue($this->product->add());

        $combination = new Combination();
        $combination->id_product = (int) $this->product->id;
        self::assertTrue($combination->add());
        $this->combinationId = (int) $combination->id;
        $combination->setAttributes([(int) $this->attribute->id]);
    }

    protected function tearDown(): void
    {
        if ($this->product && $this->product->id) {
            $this->product->delete();
        }
        if ($this->attribute && $this->attribute->id) {
            $this->attribute->delete();
        }
        if ($this->attributeGroup && $this->attributeGroup->id) {
            $this->attributeGroup->delete();
        }
        parent::tearDown();
    }

    public function testAnchorUsesPublicAttributeGroupName(): void
    {
        $separator = (string) Configuration::get('PS_ATTRIBUTE_ANCHOR_SEPARATOR');

        self::assertSame('#/color' . $separator . 'red', $this->product->getAnchor($this->combinationId));
        self::assertSame('#/' . $this->attribute->id . $separator . 'color' . $separator . 'red', $this->product->getAnchor($this->combinationId, true));
    }
}

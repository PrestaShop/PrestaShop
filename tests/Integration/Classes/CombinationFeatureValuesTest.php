<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes;

use Combination;
use Configuration;
use Db;
use PHPUnit\Framework\TestCase;
use Product;
use ProductAttribute;
use Tests\Integration\Utility\ContextMockerTrait;

class CombinationFeatureValuesTest extends TestCase
{
    use ContextMockerTrait;

    private const ID_FEATURE = 1;
    private const ID_FEATURE_VALUE = 1;

    private int $productId;
    private Combination $combination;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockContext();

        $product = new Product(null, false, (int) Configuration::get('PS_LANG_DEFAULT'));
        $product->name = 'Test combination feature values';
        $product->link_rewrite = 'test-combination-feature-values-' . uniqid();
        $product->price = 10.0;
        $product->save();
        $this->productId = (int) $product->id;

        $this->combination = new Combination();
        $this->combination->id_product = $this->productId;
        $this->combination->add();
        $this->combination->setAttributes([$this->sizeAttributeId('S')]);

        Db::getInstance()->insert('feature_product_attribute', [
            'id_feature' => self::ID_FEATURE,
            'id_product_attribute' => (int) $this->combination->id,
            'id_feature_value' => self::ID_FEATURE_VALUE,
        ]);
    }

    protected function tearDown(): void
    {
        Db::getInstance()->delete('feature_product_attribute', '`id_product_attribute` = ' . (int) $this->combination->id);
        (new Product($this->productId))->delete();
        parent::tearDown();
    }

    public function testWebserviceUpdateOfAttributesKeepsFeatureValues(): void
    {
        $this->assertTrue($this->combination->setWsProductOptionValues([['id' => $this->sizeAttributeId('M')]]));

        $this->assertSame(1, $this->countFeatureValues());
    }

    public function testDeleteRemovesFeatureValues(): void
    {
        $this->assertTrue($this->combination->delete());

        $this->assertSame(0, $this->countFeatureValues());
    }

    private function countFeatureValues(): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'feature_product_attribute`
            WHERE `id_product_attribute` = ' . (int) $this->combination->id
        );
    }

    private function sizeAttributeId(string $name): int
    {
        foreach (ProductAttribute::getAttributes((int) Configuration::get('PS_LANG_DEFAULT')) as $attribute) {
            if ($attribute['attribute_group'] === 'Size' && $attribute['name'] === $name) {
                return (int) $attribute['id_attribute'];
            }
        }

        $this->fail(sprintf('Size attribute "%s" not found', $name));
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\DataTransformer;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Form\DataTransformer\JsonListDataTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;

class JsonListDataTransformerTest extends TestCase
{
    public function testTransform(): void
    {
        $transformer = new JsonListDataTransformer();

        $this->assertSame('[]', $transformer->transform(null));
        $this->assertSame('[{"id":1,"read":true}]', $transformer->transform([['id' => 1, 'read' => true]]));
    }

    public function testReverseTransform(): void
    {
        $transformer = new JsonListDataTransformer();

        $this->assertSame([], $transformer->reverseTransform(null));
        $this->assertSame([], $transformer->reverseTransform(''));
        $this->assertSame([['id' => 1, 'read' => true]], $transformer->reverseTransform('[{"id":1,"read":true}]'));
    }

    /**
     * @dataProvider getInvalidValues
     */
    public function testReverseTransformRefusesInvalidValues(string $value): void
    {
        $this->expectException(TransformationFailedException::class);

        (new JsonListDataTransformer())->reverseTransform($value);
    }

    public static function getInvalidValues(): iterable
    {
        yield 'invalid JSON' => ['[{'];
        yield 'object' => ['{"id":1}'];
        yield 'scalar' => ['1'];
    }
}

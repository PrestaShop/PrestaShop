<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Form\DataTransformer;

use BackedEnum;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Form\DataTransformer\ValueToEnumTransformer;
use stdClass;
use Symfony\Component\Form\Exception\TransformationFailedException;

class ValueToEnumTransformerTest extends TestCase
{
    public static function getUnsupportedClasses(): iterable
    {
        yield 'non enum' => [stdClass::class];
        yield 'missing class' => [__NAMESPACE__ . '\\MissingEnum'];
        yield 'pure enum' => [PureEnum::class];
    }

    public static function getTransformValues(): iterable
    {
        yield 'string value' => ['b', StringEnum::B];
        yield 'integer value' => [2, IntegerEnum::Two];
        yield 'numeric string for an integer enum' => ['2', IntegerEnum::Two];
        yield 'negative numeric string for an integer enum' => ['-1', IntegerEnum::MinusOne];
    }

    public static function getInvalidTransformValues(): iterable
    {
        yield 'unknown value' => [StringEnum::class, 'c'];
        yield 'array' => [StringEnum::class, ['a']];
        yield 'enum' => [StringEnum::class, StringEnum::A];
        yield 'non-numeric string for an integer enum' => [IntegerEnum::class, 'two'];
        yield 'decimal string for an integer enum' => [IntegerEnum::class, '2.5'];
        yield 'zero-padded string for an integer enum' => [IntegerEnum::class, '02'];
    }

    public static function getReverseTransformValues(): iterable
    {
        yield 'string enum' => [StringEnum::B, 'b'];
        yield 'integer enum' => [IntegerEnum::Two, 2];
    }

    public static function getInvalidReverseTransformValues(): iterable
    {
        yield 'raw value' => ['a'];
        yield 'another enum' => [IntegerEnum::One];
    }

    #[DataProvider('getUnsupportedClasses')]
    public function testConstructorThrowsOnClassOtherThanBackedEnum(string $class): void
    {
        $this->expectException(LogicException::class);

        new ValueToEnumTransformer($class);
    }

    #[DataProvider('getTransformValues')]
    public function testTransform(int|string $value, BackedEnum $enum): void
    {
        $this->assertSame($enum, (new ValueToEnumTransformer($enum::class))->transform($value));
    }

    public function testTransformNull(): void
    {
        $this->assertNull((new ValueToEnumTransformer(StringEnum::class))->transform(null));
    }

    /**
     * @param class-string<BackedEnum> $class
     */
    #[DataProvider('getInvalidTransformValues')]
    public function testTransformThrowsOnInvalidValue(string $class, mixed $value): void
    {
        $this->expectException(TransformationFailedException::class);

        (new ValueToEnumTransformer($class))->transform($value);
    }

    #[DataProvider('getReverseTransformValues')]
    public function testReverseTransform(BackedEnum $enum, int|string $value): void
    {
        $this->assertSame($value, (new ValueToEnumTransformer($enum::class))->reverseTransform($enum));
    }

    public function testReverseTransformNull(): void
    {
        $this->assertNull((new ValueToEnumTransformer(StringEnum::class))->reverseTransform(null));
    }

    #[DataProvider('getInvalidReverseTransformValues')]
    public function testReverseTransformThrowsOnUnexpectedType(mixed $value): void
    {
        $this->expectException(TransformationFailedException::class);
        $this->expectExceptionMessageMatches('/^Expected an instance of/');

        (new ValueToEnumTransformer(StringEnum::class))->reverseTransform($value);
    }
}

enum StringEnum: string
{
    case A = 'a';
    case B = 'b';
}

enum IntegerEnum: int
{
    case MinusOne = -1;
    case One = 1;
    case Two = 2;
}

enum PureEnum
{
    case A;
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Util\Number;

use AllowDynamicProperties;
use Generator;
use PHPUnit\Framework\TestCase;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Util\Number\NumberExtractor;
use PrestaShop\PrestaShop\Core\Util\Number\NumberExtractorException;
use stdClass;
use Stringable;
use Symfony\Component\PropertyAccess\PropertyAccess;

class NumberExtractorTest extends TestCase
{
    /** @var NumberExtractor */
    private $numberExtractor;

    public function setUp(): void
    {
        parent::setUp();
        $this->numberExtractor = new NumberExtractor(PropertyAccess::createPropertyAccessor());
    }

    /**
     * @dataProvider getValidData
     *
     * @param array|FakeClass $resource
     * @param string $path
     * @param DecimalNumber $expectedResult
     */
    public function testItExtractsNumberFromArrayOrObject($resource, string $path, DecimalNumber $expectedResult)
    {
        $actualResult = $this->numberExtractor->extract($resource, $path);

        $this->assertTrue($expectedResult->equals($actualResult));
    }

    /**
     * @dataProvider getDataWithInvalidResourcePropertyType
     *
     * @param array|FakeClass3 $resource
     * @param string $path
     */
    public function testItThrowsExceptionWhenNonNumericValueIsProvidedInAccessedProperty($resource, string $path)
    {
        $this->expectException(NumberExtractorException::class);
        $this->expectExceptionCode(NumberExtractorException::NON_NUMERIC_PROPERTY);

        $this->numberExtractor->extract($resource, $path);
    }

    /**
     * @return Generator
     */
    public function getValidData(): Generator
    {
        $fakeClass = new FakeClass();

        yield [
            ['test' => 15],
            '[test]',
            new DecimalNumber('15'),
        ];
        yield [
            ['test' => ['hello' => '13']],
            '[test][hello]',
            new DecimalNumber('13'),
        ];
        yield [
            ['test' => ['hello' => [1 => 17.3]]],
            '[test][hello][1]',
            new DecimalNumber('17.3'),
        ];
        yield [
            $fakeClass,
            'test',
            new DecimalNumber('17'),
        ];
        yield [
            $fakeClass,
            'obj2.test2',
            new DecimalNumber('19.5'),
        ];
    }

    /**
     * @return Generator
     */
    public function getDataWithInvalidResourcePropertyType(): Generator
    {
        $obj = new FakeClass3();

        yield [
            ['test' => 'this is not a numeric value'],
            '[test]',
        ];
        yield [
            $obj,
            'notNumeric',
        ];
    }

    /**
     * @dataProvider getValidNumericEdgeCases
     *
     * @param array<mixed>|object $resource
     */
    public function testItExtractsNumericEdgeCases($resource, string $path, DecimalNumber $expectedResult): void
    {
        $actualResult = $this->numberExtractor->extract($resource, $path);

        $this->assertTrue(
            $expectedResult->equals($actualResult),
            sprintf('Expected %s, got %s', (string) $expectedResult, (string) $actualResult)
        );
    }

    /**
     * @return Generator<string, array{0: array<mixed>|object, 1: string, 2: DecimalNumber}>
     */
    public static function getValidNumericEdgeCases(): Generator
    {
        $dynamicObject = new FakeDynamicClass();
        $dynamicObject->dynamicPrice = '99.95';

        yield 'stdClass dynamic float property' => [
            (object) ['price' => 10.5],
            'price',
            new DecimalNumber('10.5'),
        ];
        yield 'stdClass nested dynamic property' => [
            (object) ['nested' => (object) ['amount' => '42.75']],
            'nested.amount',
            new DecimalNumber('42.75'),
        ];
        yield 'custom class dynamic property' => [
            $dynamicObject,
            'dynamicPrice',
            new DecimalNumber('99.95'),
        ];
        yield 'existing DecimalNumber in array' => [
            ['price' => new DecimalNumber('12.34')],
            '[price]',
            new DecimalNumber('12.34'),
        ];
        yield 'existing DecimalNumber from getter' => [
            new FakeDecimalHolder(),
            'price',
            new DecimalNumber('12.34'),
        ];
        yield 'existing DecimalNumber from public property' => [
            new FakePublicDecimalHolder(),
            'price',
            new DecimalNumber('56.78'),
        ];
        yield 'uninitialized typed public property falls back to getter' => [
            new FakeUninitializedWithGetter(),
            'price',
            new DecimalNumber('42.5'),
        ];
        yield 'static public property falls back to getter' => [
            new FakeStaticWithGetter(),
            'price',
            new DecimalNumber('99'),
        ];
        yield 'static public property falls back to static getter' => [
            new FakeStaticWithStaticGetter(),
            'price',
            new DecimalNumber('88.5'),
        ];
        yield 'snake_case static public property falls back to camelCase getter' => [
            new FakeStaticWithSnakeCaseGetter(),
            'unit_price',
            new DecimalNumber('33.25'),
        ];
        yield 'static public property falls back to getsetter' => [
            new FakeStaticWithGetsetter(),
            'price',
            new DecimalNumber('77.5'),
        ];
        yield 'static public property falls back to magic __get' => [
            new FakeStaticWithMagicGet(),
            'price',
            new DecimalNumber('55.5'),
        ];
        yield 'spaces around numeric string' => [
            ['price' => ' 12.50 '],
            '[price]',
            new DecimalNumber('12.5'),
        ];
        yield 'tab and newline around negative numeric string' => [
            ['price' => "\t-42.25\r\n"],
            '[price]',
            new DecimalNumber('-42.25'),
        ];
        yield 'form feed and vertical tab around numeric string' => [
            ['price' => "\f10\v"],
            '[price]',
            new DecimalNumber('10'),
        ];
        yield 'trailing decimal point integer' => [
            ['price' => '10.'],
            '[price]',
            new DecimalNumber('10'),
        ];
        yield 'positive sign with trailing decimal point' => [
            ['price' => '+10.'],
            '[price]',
            new DecimalNumber('10'),
        ];
        yield 'negative sign with trailing decimal point' => [
            ['price' => '-10.'],
            '[price]',
            new DecimalNumber('-10'),
        ];
        yield 'zero with trailing decimal point' => [
            ['price' => '0.'],
            '[price]',
            new DecimalNumber('0'),
        ];
        yield 'trailing decimal point with positive unsigned exponent' => [
            ['price' => '10.e2'],
            '[price]',
            new DecimalNumber('1000'),
        ];
        yield 'trailing decimal point with negative exponent' => [
            ['price' => '10.e-2'],
            '[price]',
            new DecimalNumber('0.1'),
        ];
        yield 'leading decimal point' => [
            ['price' => '.5'],
            '[price]',
            new DecimalNumber('0.5'),
        ];
        yield 'negative leading decimal point' => [
            ['price' => '-.5'],
            '[price]',
            new DecimalNumber('-0.5'),
        ];
        yield 'leading decimal point with unsigned exponent' => [
            ['price' => '.5e2'],
            '[price]',
            new DecimalNumber('50'),
        ];
        yield 'leading decimal point with negative exponent' => [
            ['price' => '.5e-2'],
            '[price]',
            new DecimalNumber('0.005'),
        ];
        yield 'scientific notation lowercase unsigned exponent' => [
            ['price' => '1e5'],
            '[price]',
            new DecimalNumber('100000'),
        ];
        yield 'scientific notation uppercase unsigned exponent' => [
            ['price' => '1E5'],
            '[price]',
            new DecimalNumber('100000'),
        ];
        yield 'scientific notation decimal unsigned exponent' => [
            ['price' => '1.5e2'],
            '[price]',
            new DecimalNumber('150'),
        ];
        yield 'scientific notation decimal signed positive exponent' => [
            ['price' => '1.5E+2'],
            '[price]',
            new DecimalNumber('150'),
        ];
        yield 'scientific notation decimal negative exponent' => [
            ['price' => '1.5e-2'],
            '[price]',
            new DecimalNumber('0.015'),
        ];
        yield 'scientific notation zero exponent' => [
            ['price' => '1e0'],
            '[price]',
            new DecimalNumber('1'),
        ];
        yield 'scientific notation signed positive zero exponent' => [
            ['price' => '1e+0'],
            '[price]',
            new DecimalNumber('1'),
        ];
        yield 'scientific notation signed negative zero exponent' => [
            ['price' => '1e-0'],
            '[price]',
            new DecimalNumber('1'),
        ];
        yield 'scientific notation exponent with leading zeros' => [
            ['price' => '1e+000000005'],
            '[price]',
            new DecimalNumber('100000'),
        ];
        yield 'zero int' => [
            ['price' => 0],
            '[price]',
            new DecimalNumber('0'),
        ];
        yield 'negative zero float' => [
            ['price' => -0.0],
            '[price]',
            new DecimalNumber('0'),
        ];
        yield 'PHP_INT_MAX' => [
            ['price' => PHP_INT_MAX],
            '[price]',
            new DecimalNumber((string) PHP_INT_MAX),
        ];
        yield 'PHP_INT_MIN' => [
            ['price' => PHP_INT_MIN],
            '[price]',
            new DecimalNumber((string) PHP_INT_MIN),
        ];
        yield 'small scientific float' => [
            ['price' => 1.0e-7],
            '[price]',
            new DecimalNumber('0.0000001'),
        ];
        yield 'PHP_FLOAT_MAX' => [
            ['price' => PHP_FLOAT_MAX],
            '[price]',
            new DecimalNumber((string) PHP_FLOAT_MAX),
        ];
        yield 'negative PHP_FLOAT_MAX' => [
            ['price' => -PHP_FLOAT_MAX],
            '[price]',
            new DecimalNumber((string) (-PHP_FLOAT_MAX)),
        ];
        yield 'smallest subnormal IEEE 754 float' => [
            ['price' => 5e-324],
            '[price]',
            new DecimalNumber((string) 5e-324),
        ];
        yield 'maximum allowed positive exponent' => [
            ['price' => '1e+1000'],
            '[price]',
            new DecimalNumber('1e+1000'),
        ];
        yield 'maximum allowed negative exponent' => [
            ['price' => '1e-1000'],
            '[price]',
            new DecimalNumber('1e-1000'),
        ];
    }

    /**
     * @dataProvider getInvalidPropertyPaths
     *
     * @param array<mixed>|object $resource
     */
    public function testItThrowsInvalidPropertyPathException($resource, string $path): void
    {
        $this->expectException(NumberExtractorException::class);
        $this->expectExceptionCode(NumberExtractorException::INVALID_PROPERTY_PATH);

        $this->numberExtractor->extract($resource, $path);
    }

    /**
     * @return Generator<string, array{0: array<mixed>|object, 1: string}>
     */
    public static function getInvalidPropertyPaths(): Generator
    {
        yield 'empty path on array' => [
            ['price' => 1],
            '',
        ];
        yield 'empty path on object' => [
            new FakeClass(),
            '',
        ];
        yield 'empty path on stdClass with empty property name' => [
            (object) ['' => 10],
            '',
        ];
        yield 'unclosed array bracket' => [
            ['price' => 1],
            '[price',
        ];
        yield 'double dot in path' => [
            new FakeClass(),
            'obj2..test2',
        ];
        yield 'leading dot in path' => [
            new FakeClass(),
            '.test',
        ];
        yield 'trailing dot in path' => [
            new FakeClass(),
            'test.',
        ];
    }

    /**
     * @dataProvider getInvalidResources
     *
     * @param mixed $resource
     */
    public function testItThrowsInvalidResourceTypeException($resource, string $path): void
    {
        $this->expectException(NumberExtractorException::class);
        $this->expectExceptionCode(NumberExtractorException::INVALID_RESOURCE_TYPE);

        $this->numberExtractor->extract($resource, $path);
    }

    /**
     * @return Generator<string, array{0: mixed, 1: string}>
     */
    public static function getInvalidResources(): Generator
    {
        yield 'null resource' => [null, '[price]'];
        yield 'string resource' => ['not-a-resource', '[price]'];
        yield 'int resource' => [42, '[price]'];
        yield 'float resource' => [3.14, '[price]'];
        yield 'bool resource' => [true, '[price]'];
        yield 'scalar intermediate in array path' => [['a' => 'scalar'], '[a][b]'];
        yield 'scalar intermediate in object path' => [(object) ['a' => 123], 'a.b'];
    }

    /**
     * @dataProvider getInaccessibleProperties
     *
     * @param array<mixed>|object $resource
     */
    public function testItThrowsNotAccessibleException($resource, string $path): void
    {
        $this->expectException(NumberExtractorException::class);
        $this->expectExceptionCode(NumberExtractorException::NOT_ACCESSIBLE);

        $this->numberExtractor->extract($resource, $path);
    }

    /**
     * @return Generator<string, array{0: array<mixed>|object, 1: string}>
     */
    public static function getInaccessibleProperties(): Generator
    {
        $unsetPublic = new FakeUnsetPublicProperty();
        unset($unsetPublic->price);

        yield 'uninitialized typed public property without getter' => [
            new FakeUninitializedPublicProperty(),
            'price',
        ];
        yield 'unset untyped public property without getter' => [
            $unsetPublic,
            'price',
        ];
        yield 'missing property on stdClass' => [
            new stdClass(),
            'missing',
        ];
        yield 'private property without getter' => [
            new FakePrivateOnlyProperty(),
            'secret',
        ];
        yield 'typed static public property without getter' => [
            new FakeStaticTypedWithoutGetter(),
            'price',
        ];
        yield 'uninitialized typed static public property without getter' => [
            new FakeStaticTypedUninitializedWithoutGetter(),
            'price',
        ];
        yield 'untyped static public property without getter' => [
            new FakeStaticUntypedWithoutGetter(),
            'price',
        ];
        yield 'typed static public property with private getter' => [
            new FakeStaticTypedWithPrivateGetter(),
            'price',
        ];
        yield 'typed static public property with required-argument getter' => [
            new FakeStaticTypedWithRequiredArgGetter(),
            'price',
        ];
        yield 'typed static public property with void getter' => [
            new FakeStaticTypedWithVoidGetter(),
            'price',
        ];
        yield 'typed static public property with static getsetter' => [
            new FakeStaticTypedWithStaticGetsetter(),
            'price',
        ];
        yield 'typed static public property with self-returning getsetter' => [
            new FakeStaticTypedWithSelfGetsetter(),
            'price',
        ];
        yield 'typed static public property with magic __call only' => [
            new FakeStaticTypedWithMagicCall(),
            'price',
        ];
    }

    /**
     * @dataProvider getNonNumericAndUnsafeValues
     *
     * @param array<mixed>|object $resource
     */
    public function testItRejectsNonNumericAndUnsafeValuesCleanly($resource, string $path, string $expectedFormattedValue): void
    {
        $this->expectException(NumberExtractorException::class);
        $this->expectExceptionCode(NumberExtractorException::NON_NUMERIC_PROPERTY);
        $this->expectExceptionMessage(sprintf(
            'Only numeric values can be converted to DecimalNumber. Got "%s"',
            $expectedFormattedValue
        ));

        $this->numberExtractor->extract($resource, $path);
    }

    public function testItRejectsStreamResourceValueCleanly(): void
    {
        $stream = fopen('php://memory', 'rb');
        $this->assertIsResource($stream);

        try {
            $this->expectException(NumberExtractorException::class);
            $this->expectExceptionCode(NumberExtractorException::NON_NUMERIC_PROPERTY);
            $this->expectExceptionMessage('Only numeric values can be converted to DecimalNumber. Got "resource (stream)"');

            $this->numberExtractor->extract(['price' => $stream], '[price]');
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return Generator<string, array{0: array<mixed>|object, 1: string, 2: string}>
     */
    public static function getNonNumericAndUnsafeValues(): Generator
    {
        yield 'array value' => [
            ['price' => [1, 2]],
            '[price]',
            'array',
        ];
        yield 'non-stringable object value' => [
            ['price' => new stdClass()],
            '[price]',
            'stdClass',
        ];
        yield 'stringable non-DecimalNumber object value' => [
            ['price' => new FakeStringableValue()],
            '[price]',
            FakeStringableValue::class,
        ];
        yield 'null array value' => [
            ['price' => null],
            '[price]',
            'null',
        ];
        yield 'null dynamic object property' => [
            (object) ['price' => null],
            'price',
            'null',
        ];
        yield 'boolean true value' => [
            ['price' => true],
            '[price]',
            'true',
        ];
        yield 'boolean false value' => [
            ['price' => false],
            '[price]',
            'false',
        ];
        yield 'positive infinity float' => [
            ['price' => INF],
            '[price]',
            'INF',
        ];
        yield 'negative infinity float' => [
            ['price' => -INF],
            '[price]',
            '-INF',
        ];
        yield 'NaN float' => [
            ['price' => NAN],
            '[price]',
            'NAN',
        ];
        yield 'empty string' => [
            ['price' => ''],
            '[price]',
            '',
        ];
        yield 'whitespace only string' => [
            ['price' => '   '],
            '[price]',
            '   ',
        ];
        yield 'trailing unit string' => [
            ['price' => '12px'],
            '[price]',
            '12px',
        ];
        yield 'hexadecimal string' => [
            ['price' => '0x10'],
            '[price]',
            '0x10',
        ];
        yield 'numeric string with underscore' => [
            ['price' => '1_000'],
            '[price]',
            '1_000',
        ];
        yield 'string INF' => [
            ['price' => 'INF'],
            '[price]',
            'INF',
        ];
        yield 'string NAN' => [
            ['price' => 'NAN'],
            '[price]',
            'NAN',
        ];
        yield 'positive exponent above bound' => [
            ['price' => '1e+1001'],
            '[price]',
            '1e+1001',
        ];
        yield 'negative exponent above bound' => [
            ['price' => '1e-1001'],
            '[price]',
            '1e-1001',
        ];
        yield 'huge unsigned exponent' => [
            ['price' => '1e1000000000'],
            '[price]',
            '1e1000000000',
        ];
        yield 'huge positive exponent OOM guard' => [
            ['price' => '1e+1000000000'],
            '[price]',
            '1e+1000000000',
        ];
        yield 'huge negative exponent OOM guard' => [
            ['price' => '1e-1000000000'],
            '[price]',
            '1e-1000000000',
        ];
        yield 'zero with huge positive exponent OOM guard' => [
            ['price' => '0e+1000000000'],
            '[price]',
            '0e+1000000000',
        ];
        yield 'overflowing exponent digits' => [
            ['price' => '1e+999999999999999999999999'],
            '[price]',
            '1e+999999999999999999999999',
        ];
    }
}

class FakeClass
{
    public $test = 17;

    private $obj2;

    private $obj3;

    public function __construct()
    {
        $this->obj2 = new FakeClass2();
        $this->obj3 = new FakeClass3();
    }

    /**
     * @return int return different number than $test property to allow checking if public property has priority against public getter
     */
    public function getTest()
    {
        return 50;
    }

    /**
     * @return FakeClass2
     */
    public function getObj2(): FakeClass2
    {
        return $this->obj2;
    }

    /**
     * @return FakeClass3
     */
    public function getObj3(): FakeClass3
    {
        return $this->obj3;
    }
}

class FakeClass2
{
    private $test2 = 19.5;

    public function getTest2(): float
    {
        return $this->test2;
    }
}

class FakeClass3
{
    private $test3 = '300.03';

    private $notNumeric = 'this string is not numeric';

    public function getTest3(): string
    {
        return $this->test3;
    }

    public function getNotNumeric(): string
    {
        return $this->notNumeric;
    }
}

/**
 * @property string $dynamicPrice
 */
#[AllowDynamicProperties]
class FakeDynamicClass
{
}

class FakeDecimalHolder
{
    public function getPrice(): DecimalNumber
    {
        return new DecimalNumber('12.34');
    }
}

class FakePublicDecimalHolder
{
    public DecimalNumber $price;

    public function __construct()
    {
        $this->price = new DecimalNumber('56.78');
    }
}

class FakeUninitializedPublicProperty
{
    public float $price;
}

class FakeUninitializedWithGetter
{
    public float $price;

    public function getPrice(): float
    {
        return 42.5;
    }
}

class FakeUnsetPublicProperty
{
    public $price = 10;
}

class FakeStaticWithGetter
{
    public static float $price = 10.0;

    public function getPrice(): float
    {
        return 99.0;
    }
}

class FakeStaticWithStaticGetter
{
    public static float $price = 10.0;

    public static function getPrice(): float
    {
        return 88.5;
    }
}

class FakeStaticWithSnakeCaseGetter
{
    public static float $unit_price = 10.0;

    public function getUnitPrice(): float
    {
        return 33.25;
    }
}

class FakeStaticWithGetsetter
{
    public static float $price = 10.0;

    public function price(): float
    {
        return 77.5;
    }
}

class FakeStaticWithMagicGet
{
    public static float $price = 10.0;

    public function __get(string $name): float
    {
        return 'price' === $name ? 55.5 : 0.0;
    }
}

class FakeStaticTypedWithoutGetter
{
    public static float $price = 10.0;
}

class FakeStaticTypedUninitializedWithoutGetter
{
    public static float $price;
}

class FakeStaticUntypedWithoutGetter
{
    public static $price = 10.0;
}

class FakeStaticTypedWithPrivateGetter
{
    public static float $price = 10.0;

    public function revealForStaticAnalysis(): float
    {
        return $this->getPrice();
    }

    private function getPrice(): float
    {
        return 99.0;
    }
}

class FakeStaticTypedWithRequiredArgGetter
{
    public static float $price = 10.0;

    public function getPrice(int $tax): float
    {
        return (float) $tax;
    }
}

class FakeStaticTypedWithVoidGetter
{
    public static float $price = 10.0;

    public function getPrice(): void
    {
    }
}

class FakeStaticTypedWithStaticGetsetter
{
    public static float $price = 10.0;

    public static function price(): float
    {
        return 66.0;
    }
}

class FakeStaticTypedWithSelfGetsetter
{
    public static float $price = 10.0;

    public function price(): self
    {
        return $this;
    }
}

class FakeStaticTypedWithMagicCall
{
    public static float $price = 10.0;

    /**
     * @param array<int, mixed> $arguments
     */
    public function __call(string $name, array $arguments): float
    {
        return 44.0;
    }
}

class FakePrivateOnlyProperty
{
    private float $secret = 10.0;

    public function revealForStaticAnalysis(): float
    {
        return $this->secret;
    }
}

class FakeStringableValue implements Stringable
{
    public function __toString(): string
    {
        return '12.34';
    }
}

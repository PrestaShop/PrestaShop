<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Util\Number;

use InvalidArgumentException as BaseInvalidArgumentException;
use PrestaShop\Decimal\DecimalNumber;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionObject;
use ReflectionType;
use ReflectionUnionType;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException;
use Symfony\Component\PropertyAccess\Exception\InvalidPropertyPathException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Throwable;

/**
 * Extracts numeric value as @var DecimalNumber from given resource
 */
class NumberExtractor
{
    /**
     * Maximum absolute scientific-notation exponent accepted when converting numeric strings.
     * Covers the full IEEE 754 double-precision float range (up to ~1.8e308 and down to ~4.9e-324)
     * while preventing unbounded memory allocation during DecimalNumber expansion.
     */
    private const MAX_DECIMAL_EXPONENT = 1000;

    /**
     * @var PropertyAccessorInterface
     */
    private $propertyAccessor;

    public function __construct(PropertyAccessorInterface $propertyAccessor)
    {
        $this->propertyAccessor = $propertyAccessor;
    }

    /**
     * If provided resource is array, access its values using brackets e.g. '[one_property][another_level_property]'
     * If provided resource is object, access its properties using dots e.g. 'myProperty.anotherProperty'
     * You can also simply provide the name of property/key to reach the value if it is not multidimensional.
     *
     * object's public property will be extracted first,
     * else it will search for getters.
     * Note: this will only work when providing exact property name,
     * but not path selector for inner objects
     *
     * e.g:
     * ->extract($myMultiDimensionalArray, '[firstDimensionKey][secondDimensionKey]')
     *
     * ->extract($productForEditing, 'priceInformation.price')
     *
     * ->extract($productEntity, 'price')
     *
     * ->extract($simpleArray, '[someKey]')
     *
     * @param array|object $resource
     * @param string $propertyPath
     *
     * @return DecimalNumber
     *
     * @throws NumberExtractorException
     */
    public function extract($resource, string $propertyPath): DecimalNumber
    {
        if (!is_array($resource) && !is_object($resource)) {
            throw new NumberExtractorException(
                'Invalid type of resource within a path given. Expected array or object',
                NumberExtractorException::INVALID_RESOURCE_TYPE
            );
        }

        if ('' === $propertyPath) {
            throw new NumberExtractorException(
                sprintf('Invalid property path "%s" provided', $propertyPath),
                NumberExtractorException::INVALID_PROPERTY_PATH
            );
        }

        if (is_object($resource)) {
            $numberFromPublicProperty = $this->extractPublicPropertyFirst($resource, $propertyPath);

            if (null !== $numberFromPublicProperty) {
                return $numberFromPublicProperty;
            }
        }

        try {
            $plainValue = $this->propertyAccessor->getValue($resource, $propertyPath);
        } catch (InvalidArgumentException|InvalidPropertyPathException $e) {
            throw new NumberExtractorException(
                sprintf('Invalid property path "%s" provided', $propertyPath),
                NumberExtractorException::INVALID_PROPERTY_PATH,
                $e
            );
        } catch (AccessException $e) {
            throw new NumberExtractorException(
                sprintf(
                    'Cannot access property "%s". It doesn\'t exist or is not public',
                    $propertyPath
                ),
                NumberExtractorException::NOT_ACCESSIBLE,
                $e
            );
        } catch (UnexpectedTypeException $e) {
            throw new NumberExtractorException(
                'Invalid type of resource within a path given. Expected array or object',
                NumberExtractorException::INVALID_RESOURCE_TYPE,
                $e
            );
        }

        return $this->toDecimalNumber($plainValue);
    }

    /**
     * Check if object contains provided public property and extract it as a DecimalNumber, else return null
     *
     * @param object $resource
     * @param string $property
     *
     * @return DecimalNumber|null
     *
     * @throws NumberExtractorException
     */
    private function extractPublicPropertyFirst(object $resource, string $property): ?DecimalNumber
    {
        if (!property_exists($resource, $property)) {
            return null;
        }

        $reflectedObj = new ReflectionObject($resource);

        if (!$reflectedObj->hasProperty($property)) {
            return null;
        }

        $reflectedProperty = $reflectedObj->getProperty($property);

        if (!$reflectedProperty->isPublic()) {
            return null;
        }

        if ($reflectedProperty->isStatic()) {
            if (!$this->hasReadableAccessor($reflectedObj, $property)) {
                throw new NumberExtractorException(
                    sprintf(
                        'Cannot access property "%s". It doesn\'t exist or is not public',
                        $property
                    ),
                    NumberExtractorException::NOT_ACCESSIBLE
                );
            }

            return null;
        }

        if (!$reflectedProperty->isInitialized($resource)) {
            return null;
        }

        return $this->toDecimalNumber($reflectedProperty->getValue($resource));
    }

    /**
     * Checks whether the object defines a public readable accessor that Symfony's
     * PropertyAccessor dispatches before falling back to direct property access.
     */
    private function hasReadableAccessor(ReflectionObject $reflectedObj, string $property): bool
    {
        $camelProp = '' === ltrim($property, '_')
            ? $property
            : str_replace(' ', '', ucwords(str_replace('_', ' ', $property)));
        $getsetter = lcfirst($camelProp);
        $accessorMethods = [
            'get' . $camelProp,
            $getsetter,
            'is' . $camelProp,
            'has' . $camelProp,
            'can' . $camelProp,
        ];

        foreach ($accessorMethods as $methodName) {
            if (!$reflectedObj->hasMethod($methodName)) {
                continue;
            }

            $method = $reflectedObj->getMethod($methodName);
            if (!$method->isPublic() || 0 !== $method->getNumberOfRequiredParameters()) {
                continue;
            }

            $returnType = $method->getReturnType();
            if ($returnType instanceof ReflectionNamedType && in_array($returnType->getName(), ['void', 'never'], true)) {
                continue;
            }

            if ($methodName === $getsetter && ($method->isStatic() || $this->isDeclaringClassType($returnType, $method->getDeclaringClass()))) {
                continue;
            }

            return true;
        }

        return $reflectedObj->hasMethod('__get') && $reflectedObj->getMethod('__get')->isPublic();
    }

    /**
     * @param ReflectionClass<object> $declaringClass
     */
    private function isDeclaringClassType(?ReflectionType $reflectionType, ReflectionClass $declaringClass): bool
    {
        if ($reflectionType instanceof ReflectionUnionType || $reflectionType instanceof ReflectionIntersectionType) {
            foreach ($reflectionType->getTypes() as $type) {
                if ($this->isDeclaringClassType($type, $declaringClass)) {
                    return true;
                }
            }

            return false;
        }

        if (!$reflectionType instanceof ReflectionNamedType || $reflectionType->isBuiltin()) {
            return false;
        }

        $name = $reflectionType->getName();
        $lowerName = strtolower($name);
        if ('self' === $lowerName) {
            $name = $declaringClass->name;
        } elseif ('parent' === $lowerName) {
            $parent = $declaringClass->getParentClass();
            if (false !== $parent) {
                $name = $parent->name;
            }
        }

        return 'static' === $lowerName || is_a($declaringClass->name, $name, true);
    }

    /**
     * @param mixed $value
     *
     * @return DecimalNumber
     *
     * @throws NumberExtractorException
     */
    private function toDecimalNumber($value): DecimalNumber
    {
        if ($value instanceof DecimalNumber) {
            return $value;
        }

        if ((is_float($value) && !is_finite($value)) || !is_numeric($value)) {
            throw $this->createNonNumericPropertyException($value);
        }

        $normalizedValue = $this->normalizeNumericString((string) $value);
        if (null === $normalizedValue) {
            throw $this->createNonNumericPropertyException($value);
        }

        try {
            return new DecimalNumber($normalizedValue);
        } catch (BaseInvalidArgumentException $e) {
            throw $this->createNonNumericPropertyException($value, $e);
        }
    }

    /**
     * Normalizes a PHP numeric string into the canonical decimal/scientific format
     * accepted by {@see DecimalNumber} while rejecting exponents outside {@see self::MAX_DECIMAL_EXPONENT}.
     */
    private function normalizeNumericString(string $value): ?string
    {
        $trimmed = trim($value, " \t\n\r\f\v");

        if (1 !== preg_match(
            '/^(?<sign>[+-])?(?:(?<int>\d+)(?:\.(?<frac>\d*))?|\.(?<onlyFrac>\d+))(?:[eE](?<expSign>[+-])?(?<exp>\d+))?$/D',
            $trimmed,
            $matches
        )) {
            return null;
        }

        $sign = $matches['sign'] ?? '';
        $intPart = $matches['int'] ?? '';
        $fracPart = ($matches['frac'] ?? '') !== '' ? $matches['frac'] : ($matches['onlyFrac'] ?? '');
        $expDigits = $matches['exp'] ?? '';

        $result = $sign . ('' !== $intPart ? $intPart : '0');
        if ('' !== $fracPart) {
            $result .= '.' . $fracPart;
        }

        if ('' !== $expDigits) {
            $trimmedExp = ltrim($expDigits, '0');
            if ('' !== $trimmedExp) {
                $maxExpDigits = strlen((string) self::MAX_DECIMAL_EXPONENT);
                if (strlen($trimmedExp) > $maxExpDigits || (int) $trimmedExp > self::MAX_DECIMAL_EXPONENT) {
                    return null;
                }

                $expSign = ($matches['expSign'] ?? '') !== '' ? $matches['expSign'] : '+';
                $result .= 'e' . $expSign . $trimmedExp;
            }
        }

        return $result;
    }

    /**
     * @param mixed $value
     */
    private function createNonNumericPropertyException($value, ?Throwable $previous = null): NumberExtractorException
    {
        return new NumberExtractorException(
            sprintf(
                'Only numeric values can be converted to DecimalNumber. Got "%s"',
                $this->formatValueForError($value)
            ),
            NumberExtractorException::NON_NUMERIC_PROPERTY,
            $previous
        );
    }

    /**
     * @param mixed $value
     */
    private function formatValueForError($value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (null === $value) {
            return 'null';
        }

        return get_debug_type($value);
    }
}

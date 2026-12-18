<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\DataTransformer;

use BackedEnum;
use LogicException;
use ReflectionEnum;
use ReflectionException;
use ReflectionNamedType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use TypeError;
use ValueError;

/**
 * @template T of BackedEnum
 */
final class ValueToEnumTransformer implements DataTransformerInterface
{
    private readonly bool $isIntBacked;

    /**
     * @param class-string<T> $class
     *
     * @throws LogicException if the class is not a backed enum
     */
    public function __construct(
        private readonly string $class,
    ) {
        try {
            $backingType = (new ReflectionEnum($class))->getBackingType();
        } catch (ReflectionException) {
            $backingType = null;
        }

        if (!$backingType instanceof ReflectionNamedType) {
            throw new LogicException(\sprintf('The "%s" class is not a backed enum.', $class));
        }

        $this->isIntBacked = 'int' === $backingType->getName();
    }

    /**
     * @return T|null
     *
     * @throws TransformationFailedException
     */
    public function transform(mixed $value): ?BackedEnum
    {
        if (null === $value) {
            return null;
        }

        // a value read from a request is always a string
        if ($this->isIntBacked && \is_string($value) && (string) (int) $value === $value) {
            $value = (int) $value;
        }

        try {
            return $this->class::from($value);
        } catch (TypeError|ValueError $e) {
            throw new TransformationFailedException($e->getMessage(), $e->getCode(), $e);
        }
    }

    /**
     * @param T|null $value
     *
     * @throws TransformationFailedException
     */
    public function reverseTransform(mixed $value): int|string|null
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof $this->class) {
            throw new TransformationFailedException(\sprintf('Expected an instance of "%s".', $this->class));
        }

        return $value->value;
    }
}

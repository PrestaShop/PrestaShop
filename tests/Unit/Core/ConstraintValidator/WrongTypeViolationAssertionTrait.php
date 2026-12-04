<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ConstraintValidator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Validation;

trait WrongTypeViolationAssertionTrait
{
    private function assertWrongTypeViolation(
        mixed $value,
        Constraint $constraint,
        ConstraintValidatorInterface $constraintValidator,
        string $expectedType
    ): void {
        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                $constraint->validatedBy() => $constraintValidator,
            ]))
            ->getValidator()
        ;

        $violations = $validator->validate($value, $constraint);

        self::assertCount(1, $violations);
        self::assertSame(
            sprintf('This value should be of type %s.', $expectedType),
            $violations->get(0)->getMessage()
        );
    }
}

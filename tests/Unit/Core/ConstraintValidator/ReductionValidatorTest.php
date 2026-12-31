<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ConstraintValidator;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\Reduction;
use PrestaShop\PrestaShop\Core\ConstraintValidator\ReductionValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

class ReductionValidatorTest extends ConstraintValidatorTestCase
{
    use WrongTypeViolationAssertionTrait;

    public function testWrongValueTypeIsConvertedToViolation(): void
    {
        $this->assertWrongTypeViolation(
            'invalid',
            new Reduction(),
            $this->createValidator(),
            'array'
        );
    }

    protected function createValidator(): ReductionValidator
    {
        return new ReductionValidator();
    }
}

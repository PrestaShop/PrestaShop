<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ConstraintValidator;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DateRange;
use PrestaShop\PrestaShop\Core\ConstraintValidator\DateRangeValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

class DateRangeValidatorTest extends ConstraintValidatorTestCase
{
    use WrongTypeViolationAssertionTrait;

    public function testWrongValueTypeIsConvertedToViolation(): void
    {
        $this->assertWrongTypeViolation(
            'invalid',
            new DateRange(),
            $this->createValidator(),
            'array'
        );
    }

    protected function createValidator(): DateRangeValidator
    {
        return new DateRangeValidator();
    }
}

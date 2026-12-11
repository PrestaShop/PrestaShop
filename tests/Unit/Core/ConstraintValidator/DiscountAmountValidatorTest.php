<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\ConstraintValidator;

use PrestaShop\PrestaShop\Core\ConstraintValidator\Constraints\DiscountAmount;
use PrestaShop\PrestaShop\Core\ConstraintValidator\DiscountAmountValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

class DiscountAmountValidatorTest extends ConstraintValidatorTestCase
{
    use WrongTypeViolationAssertionTrait;

    public function testWrongValueTypeIsConvertedToViolation(): void
    {
        $this->assertWrongTypeViolation(
            'invalid',
            new DiscountAmount(),
            $this->createValidator(),
            'array'
        );
    }

    protected function createValidator(): DiscountAmountValidator
    {
        return new DiscountAmountValidator();
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Employee\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Employee\Exception\InvalidEmployeeIdException;
use PrestaShop\PrestaShop\Core\Domain\Employee\ValueObject\EmployeeId;

class EmployeeIdTest extends TestCase
{
    #[DataProvider('getValidValues')]
    public function testItCreatesEmployeeWithValidValues($employeId): void
    {
        $employeeId = new EmployeeId($employeId);

        $this->assertEquals($employeId, $employeeId->getValue());
    }

    public static function getValidValues(): iterable
    {
        yield [0];
        yield [1];
    }

    #[DataProvider('getInvalidValues')]
    public function testItExceptionThrownWithInvalidValues($employeId): void
    {
        $this->expectException(InvalidEmployeeIdException::class);
        new EmployeeId($employeId);
    }

    public static function getInvalidValues(): iterable
    {
        yield ['-1'];
        yield ['1.1'];
        yield ['a'];
        yield ['+'];
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\BusinessEntity\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\SetBusinessEntityIdentifiersCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierData;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

class SetBusinessEntityIdentifiersCommandTest extends TestCase
{
    public function testItExposesWhatItWasGiven(): void
    {
        $shopConstraint = ShopConstraint::shop(1);

        $command = new SetBusinessEntityIdentifiersCommand(7, [
            ['businessIdentifierId' => 4, 'value' => 'FR12345678901'],
            ['businessIdentifierId' => 11, 'value' => '12345678900012'],
        ], $shopConstraint);

        $this->assertSame(7, $command->getBusinessEntityId()->getValue());
        $this->assertEquals(
            [new BusinessEntityIdentifierData(4, 'FR12345678901'), new BusinessEntityIdentifierData(11, '12345678900012')],
            $command->getIdentifiers()->toArray()
        );
        $this->assertSame($shopConstraint, $command->getShopConstraint());
    }

    public function testItRejectsAnInvalidBusinessEntityId(): void
    {
        $this->expectException(BusinessEntityConstraintException::class);

        new SetBusinessEntityIdentifiersCommand(0, [['businessIdentifierId' => 4, 'value' => 'FR12345678901']], ShopConstraint::shop(1));
    }

    public function testItRejectsAnEmptyIdentifierList(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::MISSING_IDENTIFIER);

        new SetBusinessEntityIdentifiersCommand(7, [], ShopConstraint::shop(1));
    }

    public function testItRejectsTheSameIdentifierTypeTwice(): void
    {
        $this->expectException(BusinessEntityIdentifierConstraintException::class);
        $this->expectExceptionCode(BusinessEntityIdentifierConstraintException::DUPLICATE_IDENTIFIER_TYPE);

        new SetBusinessEntityIdentifiersCommand(7, [
            ['businessIdentifierId' => 4, 'value' => 'FR11111111111'],
            ['businessIdentifierId' => 4, 'value' => 'FR22222222222'],
        ], ShopConstraint::shop(1));
    }
}

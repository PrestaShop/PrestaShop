<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Product\SpecificPrice\Command;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\NoCountryId;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\NoCurrencyId;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\NoGroupId;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\NoCombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\AddSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\NoShopId;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;
use PrestaShop\PrestaShop\Core\Util\DateTime\DateTime;
use PrestaShop\PrestaShop\Core\Util\DateTime\NullDateTime;

class AddSpecificPriceCommandTest extends TestCase
{
    public function testNullDatesGiveAnOpenPeriod(): void
    {
        $command = $this->createCommand(null, null);

        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeFrom());
        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeTo());
        $this->assertSame(DateTime::NULL_DATETIME, $command->getDateTimeFrom()->format(DateTime::DEFAULT_DATETIME_FORMAT));
        $this->assertSame(DateTime::NULL_DATETIME, $command->getDateTimeTo()->format(DateTime::DEFAULT_DATETIME_FORMAT));
    }

    public function testNullDateSettersRemoveTheDates(): void
    {
        $command = $this->createCommand(
            new DateTimeImmutable('2026-01-01 00:00:00'),
            new DateTimeImmutable('2026-12-31 23:59:59')
        );
        $this->assertSame('2026-01-01 00:00:00', $command->getDateTimeFrom()->format(DateTime::DEFAULT_DATETIME_FORMAT));
        $this->assertSame('2026-12-31 23:59:59', $command->getDateTimeTo()->format(DateTime::DEFAULT_DATETIME_FORMAT));

        $command->setDateTimeFrom(null);
        $command->setDateTimeTo(null);

        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeFrom());
        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeTo());
    }

    public function testNullConditionsApplyToEvery(): void
    {
        $command = $this->createCommand(null, null);
        $command
            ->setShopId(1)
            ->setCombinationId(1)
            ->setCurrencyId(1)
            ->setCountryId(1)
            ->setGroupId(1)
            ->setCustomerId(1)
        ;

        $command
            ->setShopId(null)
            ->setCombinationId(null)
            ->setCurrencyId(null)
            ->setCountryId(null)
            ->setGroupId(null)
            ->setCustomerId(null)
        ;

        $this->assertInstanceOf(NoShopId::class, $command->getShopId());
        $this->assertInstanceOf(NoCombinationId::class, $command->getCombinationId());
        $this->assertInstanceOf(NoCurrencyId::class, $command->getCurrencyId());
        $this->assertInstanceOf(NoCountryId::class, $command->getCountryId());
        $this->assertInstanceOf(NoGroupId::class, $command->getGroupId());
        $this->assertSame(0, $command->getCustomerId());
    }

    private function createCommand(?DateTimeImmutable $dateTimeFrom, ?DateTimeImmutable $dateTimeTo): AddSpecificPriceCommand
    {
        return new AddSpecificPriceCommand(
            1,
            Reduction::TYPE_AMOUNT,
            '10',
            true,
            '-1',
            1,
            $dateTimeFrom,
            $dateTimeTo
        );
    }
}

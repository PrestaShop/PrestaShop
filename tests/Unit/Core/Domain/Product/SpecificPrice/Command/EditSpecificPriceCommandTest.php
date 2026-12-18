<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Product\SpecificPrice\Command;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\NoCurrencyId;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\NoGroupId;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\NoCombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command\EditSpecificPriceCommand;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\NoShopId;
use PrestaShop\PrestaShop\Core\Util\DateTime\DateTime;
use PrestaShop\PrestaShop\Core\Util\DateTime\NullDateTime;

class EditSpecificPriceCommandTest extends TestCase
{
    /**
     * The handler only updates the fields that are not null: a field that is not set must stay null.
     */
    public function testFieldsNotSetStayNull(): void
    {
        $command = new EditSpecificPriceCommand(1);

        $this->assertNull($command->getDateTimeFrom());
        $this->assertNull($command->getDateTimeTo());
        $this->assertNull($command->getShopId());
        $this->assertNull($command->getCombinationId());
        $this->assertNull($command->getCurrencyId());
        $this->assertNull($command->getCountryId());
        $this->assertNull($command->getGroupId());
        $this->assertNull($command->getCustomerId());
    }

    public function testNullDatesRemoveTheDates(): void
    {
        $command = new EditSpecificPriceCommand(1);
        $command->setDateTimeFrom(null);
        $command->setDateTimeTo(null);

        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeFrom());
        $this->assertInstanceOf(NullDateTime::class, $command->getDateTimeTo());
        $this->assertSame(DateTime::NULL_DATETIME, $command->getDateTimeFrom()->format(DateTime::DEFAULT_DATETIME_FORMAT));
        $this->assertSame(DateTime::NULL_DATETIME, $command->getDateTimeTo()->format(DateTime::DEFAULT_DATETIME_FORMAT));
    }

    public function testNullConditionsApplyToEvery(): void
    {
        $command = new EditSpecificPriceCommand(1);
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
        $this->assertSame(0, $command->getCountryId());
        $this->assertInstanceOf(NoGroupId::class, $command->getGroupId());
        $this->assertSame(0, $command->getCustomerId());
    }
}

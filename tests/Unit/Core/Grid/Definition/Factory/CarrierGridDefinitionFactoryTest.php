<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Grid\Definition\Factory;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Carrier\ValueObject\DeliveryType;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\CarrierGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinitionInterface;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Translation\IdentityTranslator;

class CarrierGridDefinitionFactoryTest extends TestCase
{
    public function testTheDeliveryTypeColumnComesBetweenTheDelayAndTheStatus(): void
    {
        $columnIds = array_column($this->getDefinition()->getColumns()->toArray(), 'id');

        $delayPosition = array_search('delay', $columnIds, true);
        $this->assertSame(['delay', 'delivery_type', 'active'], array_slice($columnIds, (int) $delayPosition, 3));
    }

    public function testTheDeliveryTypeFilterOffersTheAvailableValues(): void
    {
        $filter = $this->getDefinition()->getFilters()->all()['delivery_type'];

        $this->assertSame(ChoiceType::class, $filter->getType());
        $this->assertSame('delivery_type', $filter->getAssociatedColumn());
        $this->assertSame(DeliveryType::AVAILABLE_VALUES, array_values($filter->getTypeOptions()['choices']));
    }

    private function getDefinition(): GridDefinitionInterface
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(0);

        $factory = new CarrierGridDefinitionFactory($this->createStub(HookDispatcherInterface::class), 'ps_', $connection);
        $factory->setTranslator(new IdentityTranslator());

        return $factory->getDefinition();
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\ApiPlatform\Provider;

use ApiPlatform\Metadata\Get;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Domain\Feature\Query\GetFeatureForEditing;
use PrestaShopBundle\ApiPlatform\ContextParametersProvider;
use PrestaShopBundle\ApiPlatform\Provider\QueryProvider;
use PrestaShopBundle\ApiPlatform\Serializer\CQRSApiSerializer;
use stdClass;

class QueryProviderTest extends TestCase
{
    public function testShopContextParametersDoNotFillTheResource(): void
    {
        [$queryData, $resourceData] = $this->provide(
            ['featureId' => 1],
            ['shopId' => '1', 'shopGroupId' => '1', 'shopIds' => '1,2', 'allShops' => '1', 'other' => 'value'],
        );

        $this->assertSame('1,2', $queryData['shopIds']);
        $this->assertSame(['featureId' => 1, 'other' => 'value', '_context' => ['shopId' => 1], 'position' => 3], $resourceData);
    }

    public function testShopIdOfTheUriIsKept(): void
    {
        [, $resourceData] = $this->provide(['shopId' => 2], ['shopId' => '1']);

        $this->assertSame(2, $resourceData['shopId']);
    }

    /**
     * @return array<int, array> the data the query then the resource are built from
     */
    private function provide(array $uriVariables, array $filters): array
    {
        $queryBus = $this->createMock(CommandBusInterface::class);
        $queryBus->method('handle')->willReturn(new stdClass());

        $contextParametersProvider = $this->createMock(ContextParametersProvider::class);
        $contextParametersProvider->method('getContextParameters')->willReturn(['_context' => ['shopId' => 1]]);

        $denormalizedData = [];
        $serializer = $this->createMock(CQRSApiSerializer::class);
        $serializer->method('normalize')->willReturn(['position' => 3]);
        $serializer->method('denormalize')->willReturnCallback(function (array $data) use (&$denormalizedData): stdClass {
            $denormalizedData[] = $data;

            return new stdClass();
        });

        $operation = new Get(class: stdClass::class, extraProperties: ['CQRSQuery' => GetFeatureForEditing::class]);
        (new QueryProvider($queryBus, $serializer, $contextParametersProvider))->provide($operation, $uriVariables, ['filters' => $filters]);

        return $denormalizedData;
    }
}

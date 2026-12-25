<?php

/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Command;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operations;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\CommandBus\Parser\CommandDefinitionParser;
use PrestaShopBundle\ApiPlatform\Scopes\ApiResourceScopesExtractorInterface;
use PrestaShopBundle\Command\ListCommandsAndQueriesCommand;
use Symfony\Component\Console\Tester\CommandTester;

class ListCommandsAndQueriesCommandTest extends TestCase
{
    /** @var CommandTester */
    private $commandTester;

    /**
     * @var ResourceNameCollectionFactoryInterface|MockObject
     */
    private $resourceNameCollectionMock;

    /**
     * @var ResourceMetadataCollectionFactoryInterface|MockObject
     */
    private $resourceMetadataCollectionMock;

    /**
     * @var ApiResourceScopesExtractorInterface|MockObject
     */
    private $apiResourceScopesExtractorMock;

    public function setUp(): void
    {
        $this->resourceNameCollectionMock = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $this->resourceMetadataCollectionMock = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $this->apiResourceScopesExtractorMock = $this->createMock(ApiResourceScopesExtractorInterface::class);

        $command = new ListCommandsAndQueriesCommand(
            new CommandDefinitionParser(),
            $this->getListOfCQRSCommands(),
            $this->resourceNameCollectionMock,
            $this->resourceMetadataCollectionMock,
            $this->apiResourceScopesExtractorMock,
            '/test/modules/'
        );

        $this->commandTester = new CommandTester($command);

        parent::setUp();
    }

    #[DataProvider('optionsProvider')]
    public function testExecute(array $options, string $result): void
    {
        $this->resourceNameCollectionMock->method('create')->willReturn(new ResourceNameCollection());
        $this->resourceMetadataCollectionMock->method('create')->willReturn(new ResourceMetadataCollection(''));
        $this->apiResourceScopesExtractorMock->method('getAllApiResourceScopes')->willReturn([]);

        $this->commandTester->execute($options);

        static::assertEquals($result,
            $this->commandTester->getDisplay()
        );
    }

    public static function optionsProvider(): array
    {
        return [
            [
                [],
                "1.\nClass: PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\DeleteCustomerThreadCommand\nType: Command\n\n\n2.\nClass: PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\BulkDeleteCustomerThreadCommand\nType: Command\n\n\n3.\nClass: PrestaShop\PrestaShop\Core\Domain\CustomerMessage\Command\AddOrderCustomerMessageCommand\nType: Command\nThis command adds/sends message to the customer related with the order.\n\n4.\nClass: PrestaShop\PrestaShop\Core\Domain\CustomerService\Query\GetCustomerThreadForViewing\nType: Query\nGets customer thread for viewing\n\n",
            ],
            [
                [
                    '--domain' => ['CustomerMessage'],
                ],
                "3.\nClass: PrestaShop\PrestaShop\Core\Domain\CustomerMessage\Command\AddOrderCustomerMessageCommand\nType: Command\nThis command adds/sends message to the customer related with the order.\n\n",
            ],
            [
                [
                    '--format' => 'simple',
                ],
                "PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\DeleteCustomerThreadCommand NOT OK\nPrestaShop\PrestaShop\Core\Domain\CustomerService\Command\BulkDeleteCustomerThreadCommand NOT OK\nPrestaShop\PrestaShop\Core\Domain\CustomerMessage\Command\AddOrderCustomerMessageCommand NOT OK\nPrestaShop\PrestaShop\Core\Domain\CustomerService\Query\GetCustomerThreadForViewing NOT OK\n",
            ],
            [
                [
                    '--domain' => ['CustomerMessage'],
                    '--format' => 'simple',
                ],
                "PrestaShop\PrestaShop\Core\Domain\CustomerMessage\Command\AddOrderCustomerMessageCommand NOT OK\n",
            ],
        ];
    }

    /**
     * @return string[]
     */
    private function getListOfCQRSCommands(): array
    {
        return [
            "PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\DeleteCustomerThreadCommand",
            "PrestaShop\PrestaShop\Core\Domain\CustomerService\Command\BulkDeleteCustomerThreadCommand",
            "PrestaShop\PrestaShop\Core\Domain\CustomerMessage\Command\AddOrderCustomerMessageCommand",
            "PrestaShop\PrestaShop\Core\Domain\CustomerService\Query\GetCustomerThreadForViewing",
        ];
    }

    public function testExecuteWithCoreApiClientResource(): void
    {
        // Create a real core ApiClient GET operation
        $getCoreOperation = new Get(
            uriTemplate: '/api-clients/infos',
            extraProperties: [
                'CQRSQuery' => 'PrestaShop\PrestaShop\Core\Domain\ApiClient\Query\GetApiClientForEditing',
            ]
        );

        // Mock core API resource with the operation
        $coreApiResource = $this->createMock(ApiResource::class);
        $coreApiResource->method('getOperations')->willReturn(new Operations([$getCoreOperation]));

        // Create a real ResourceMetadataCollection since it's final
        $resourceMetadataCollection = new ResourceMetadataCollection('ApiClient', [$coreApiResource]);

        // Mock the factory to return our collection
        $resourceMetadataCollectionFactory = $this->createMock(ResourceMetadataCollectionFactoryInterface::class);
        $resourceMetadataCollectionFactory->method('create')->willReturn($resourceMetadataCollection);

        // Mock resource name collection
        $resourceNameCollection = new ResourceNameCollection(['ApiClient']);
        $resourceNameCollectionFactory = $this->createMock(ResourceNameCollectionFactoryInterface::class);
        $resourceNameCollectionFactory->method('create')->willReturn($resourceNameCollection);

        // Mock API resource scopes extractor to return no module scopes
        $apiResourceScopesExtractor = $this->createMock(ApiResourceScopesExtractorInterface::class);
        $apiResourceScopesExtractor->method('getAllApiResourceScopes')->willReturn([]);

        $command = new ListCommandsAndQueriesCommand(
            new CommandDefinitionParser(),
            [
                'PrestaShop\PrestaShop\Core\Domain\ApiClient\Query\GetApiClientForEditing',
            ],
            $resourceNameCollectionFactory,
            $resourceMetadataCollectionFactory,
            $apiResourceScopesExtractor,
            '/test/modules/'
        );

        $commandTester = new CommandTester($command);
        $commandTester->execute(['--hasApiEndpoint' => 'true']);

        $output = $commandTester->getDisplay();

        // Verify the core ApiClient endpoint is correctly detected
        $this->assertStringContainsString('GET /api-clients/infos', $output);
        $this->assertStringContainsString('GetApiClientForEditing', $output);
        $this->assertStringContainsString('PrestaShop\PrestaShop\Core\Domain\ApiClient\Query\GetApiClientForEditing', $output);
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\DependencyInjection\Compiler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;
use PrestaShop\PrestaShop\Core\Storage\StorageRegistryInterface;
use PrestaShopBundle\DependencyInjection\Compiler\StorageCollectorPass;
use PrestaShopBundle\Storage\StorageRegistry;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

class StorageCollectorPassTest extends TestCase
{
    public function testTaggedStoragesAreRegisteredInTheRegistry(): void
    {
        $container = $this->createContainer();
        $this->addStorage($container, 'prestashop.storage.images', 'images');
        $this->addStorage($container, 'my_module.storage.invoices', 'my_module_invoices');

        (new StorageCollectorPass())->process($container);

        $this->assertSame(
            ['images', 'my_module_invoices'],
            $container->getDefinition(StorageRegistryInterface::class)->getArgument('$names')
        );
    }

    public function testAModuleCannotReuseTheNameOfACoreStorage(): void
    {
        $container = $this->createContainer();
        $this->addStorage($container, 'my_module.storage.images', 'images');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('belongs to a core storage');
        (new StorageCollectorPass())->process($container);
    }

    public function testTwoServicesCannotDeclareTheSameName(): void
    {
        $container = $this->createContainer();
        $this->addStorage($container, 'my_module.storage.a', 'my_module_files');
        $this->addStorage($container, 'other_module.storage.b', 'my_module_files');

        $this->expectException(InvalidArgumentException::class);
        (new StorageCollectorPass())->process($container);
    }

    public function testATagWithoutNameIsRefused(): void
    {
        $container = $this->createContainer();
        $container->register('my_module.storage', StorageInterface::class)->addTag(StorageCollectorPass::STORAGE_TAG);

        $this->expectException(InvalidArgumentException::class);
        (new StorageCollectorPass())->process($container);
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(StorageRegistryInterface::class, StorageRegistry::class);

        return $container;
    }

    private function addStorage(ContainerBuilder $container, string $serviceId, string $name): void
    {
        $container->register($serviceId, StorageInterface::class)->addTag(StorageCollectorPass::STORAGE_TAG, ['storage_name' => $name]);
    }
}

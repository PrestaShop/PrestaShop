<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Storage;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\Storage\StorageProjectConfig;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;

class StorageProjectConfigTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/ps_storage_project_' . bin2hex(random_bytes(6));
        mkdir($this->projectDir . '/app/config', 0o755, true);
    }

    protected function tearDown(): void
    {
        (new SymfonyFilesystem())->remove($this->projectDir);
    }

    public function testTheProjectFileRedefinesTheFilesystemOfAStorage(): void
    {
        file_put_contents($this->projectDir . '/' . StorageProjectConfig::PATH, <<<'YAML'
            services:
              prestashop.filesystem.memory_images:
                class: League\Flysystem\Filesystem
                arguments:
                  - !service
                      class: League\Flysystem\InMemory\InMemoryFilesystemAdapter
              prestashop.filesystem.images: '@prestashop.filesystem.memory_images'
            YAML);
        $container = $this->createContainer();

        StorageProjectConfig::load($container, $this->projectDir);

        $this->assertSame('prestashop.filesystem.memory_images', (string) $container->getAlias('prestashop.filesystem.images'));
        $container->compile();
        $this->assertInstanceOf(Filesystem::class, $container->get('storage.images'));
        $this->assertTrue($this->hasExistenceResource($container), 'The container is rebuilt when the file is deleted.');
    }

    public function testTheCoreFilesystemIsKeptWithoutProjectFile(): void
    {
        $container = $this->createContainer();

        StorageProjectConfig::load($container, $this->projectDir);

        $this->assertFalse($container->hasAlias('prestashop.filesystem.images'));
        $this->assertTrue($container->hasDefinition('prestashop.filesystem.images'));
        $this->assertTrue($this->hasExistenceResource($container), 'The container is rebuilt when the file is created.');
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition('prestashop.filesystem.images', new Definition(Filesystem::class, [new Definition(InMemoryFilesystemAdapter::class)]));
        $container->setAlias('storage.images', 'prestashop.filesystem.images')->setPublic(true);

        return $container;
    }

    private function hasExistenceResource(ContainerBuilder $container): bool
    {
        foreach ($container->getResources() as $resource) {
            if ($resource instanceof FileExistenceResource && $resource->getResource() === $this->projectDir . '/' . StorageProjectConfig::PATH) {
                return true;
            }
        }

        return false;
    }
}

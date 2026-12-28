<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Storage;

use PrestaShop\PrestaShop\Adapter\ContainerBuilder;
use PrestaShop\PrestaShop\Core\Storage\PublicStorageInterface;
use PrestaShop\PrestaShop\Core\Storage\StorageRegistryInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The storages are defined once for every container: a definition the legacy front-office container
 * cannot build would break the boot of every kernel, the back office included.
 */
class StorageContainersTest extends KernelTestCase
{
    private const STORAGES = ['downloads', 'images', 'modules_private', 'modules_public', 'uploads'];

    public function testTheKernelBuildsEveryStorage(): void
    {
        self::bootKernel();

        $this->assertBuildsEveryStorage(self::getContainer());
    }

    public function testTheFrontOfficeContainerBuildsEveryStorage(): void
    {
        $this->assertBuildsEveryStorage(ContainerBuilder::getContainer('front', true));
    }

    private function assertBuildsEveryStorage(ContainerInterface $container): void
    {
        $registry = $container->get(StorageRegistryInterface::class);
        $this->assertInstanceOf(StorageRegistryInterface::class, $registry);
        $this->assertSame(self::STORAGES, $registry->getNames());

        foreach (self::STORAGES as $name) {
            $this->assertSame($registry->get($name), $container->get('prestashop.storage.' . $name));
        }
        $images = $registry->get('images');
        $this->assertInstanceOf(PublicStorageInterface::class, $images);
        $this->assertStringEndsWith('/img/p/1.jpg', $images->publicUrl('p/1.jpg'));
    }
}

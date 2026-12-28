<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Storage;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Storage\Exception\UnknownStorageException;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;
use PrestaShopBundle\Storage\StorageRegistry;
use Symfony\Component\DependencyInjection\ServiceLocator;

class StorageRegistryTest extends TestCase
{
    public function testItResolvesTheStoragesByName(): void
    {
        $images = $this->createMock(StorageInterface::class);
        $registry = new StorageRegistry(new ServiceLocator(['images' => fn () => $images]), ['images']);

        $this->assertTrue($registry->has('images'));
        $this->assertFalse($registry->has('missing'));
        $this->assertSame(['images'], $registry->getNames());
        $this->assertSame($images, $registry->get('images'));
    }

    public function testAnUnknownNameThrows(): void
    {
        $registry = new StorageRegistry(new ServiceLocator([]), []);

        $this->expectException(UnknownStorageException::class);
        $registry->get('missing');
    }
}

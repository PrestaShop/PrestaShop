<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Storage;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\Visibility;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\PublicUrlGeneratorInterface;
use PrestaShopBundle\Storage\FlysystemPublicStorage;
use PrestaShopBundle\Storage\FlysystemStorage;
use PrestaShopBundle\Storage\ShopFilesystemPublicUrlGenerator;

class FlysystemStorageTest extends TestCase
{
    public function testTheVisibilityIsTheOneConfiguredOnTheFilesystem(): void
    {
        $private = new Filesystem(new InMemoryFilesystemAdapter(Visibility::PRIVATE));
        $public = new Filesystem(new InMemoryFilesystemAdapter(Visibility::PRIVATE), ['visibility' => Visibility::PUBLIC]);
        $storage = new FlysystemStorage($private);
        $publicStorage = new FlysystemPublicStorage($public, ['png']);

        $storage->write('file.txt', 'content');
        $storage->copy('file.txt', 'copy.txt');
        $publicStorage->write('image.png', 'content');
        $publicStorage->move('image.png', 'moved.png');

        $this->assertSame(Visibility::PRIVATE, $private->visibility('file.txt'));
        $this->assertSame(Visibility::PRIVATE, $private->visibility('copy.txt'));
        $this->assertSame(Visibility::PUBLIC, $public->visibility('moved.png'));
    }

    public function testPublicUrlOfTheLocalDiskIsBuiltFromTheShop(): void
    {
        $generator = $this->createMock(PublicUrlGeneratorInterface::class);
        $generator->expects($this->exactly(3))
            ->method('generate')
            ->willReturnCallback(fn (string $webPath, string $path, ?int $shopId) => sprintf('https://shop%d.test/%s%s', $shopId ?? 1, $webPath, $path));
        $filesystem = new Filesystem(
            new InMemoryFilesystemAdapter(),
            publicUrlGenerator: new ShopFilesystemPublicUrlGenerator('img/', fn () => $generator)
        );
        $storage = new FlysystemPublicStorage($filesystem, ['png']);

        $this->assertSame('https://shop1.test/img/p/1/1.png', $storage->publicUrl('/p/1/1.png'));
        $this->assertSame('https://shop2.test/img/p/1/1.png', $storage->publicUrl('p/1/1.png', 2));
        $this->assertSame('https://shop1.test/img/feed%231%20%3F.png', $storage->publicUrl('feed#1 ?.png'));
    }

    public function testPublicUrlComesFromTheFilesystemWhateverTheShop(): void
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter(), ['public_url' => 'https://cdn.test/img']);
        $storage = new FlysystemPublicStorage($filesystem, ['png']);

        $this->assertSame('https://cdn.test/img/p/1/1.png', $storage->publicUrl('p/1/1.png', 2));
        $this->assertSame('https://cdn.test/img/feed%231%20%3F.png', $storage->publicUrl('feed#1 ?.png'));
    }

    /**
     * A bucket configured without "public_url" must not get the URL of a file the shop does not have
     */
    public function testPublicUrlFailsWhenTheFilesystemHasNone(): void
    {
        $storage = new FlysystemPublicStorage(new Filesystem(new InMemoryFilesystemAdapter()), ['png']);

        $this->expectException(StorageOperationException::class);
        $this->expectExceptionMessage('public_url');
        $storage->publicUrl('p/1/1.png');
    }

    public function testWithFilesystemKeepsTheRulesOfTheStorage(): void
    {
        $storage = new FlysystemPublicStorage(new Filesystem(new InMemoryFilesystemAdapter()), ['png']);
        $target = new Filesystem(new InMemoryFilesystemAdapter(), ['public_url' => 'https://cdn.test']);

        $copy = $storage->withFilesystem($target);
        $copy->write('image.png', 'content');

        $this->assertInstanceOf(FlysystemPublicStorage::class, $copy);
        $this->assertTrue($target->fileExists('image.png'));
        $this->assertFalse($storage->fileExists('image.png'));
        $this->assertSame('https://cdn.test/image.png', $copy->publicUrl('image.png'));
    }
}

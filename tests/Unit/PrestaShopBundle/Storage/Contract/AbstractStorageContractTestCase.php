<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Storage\Contract;

use Closure;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileTypeNotAllowedException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;
use PrestaShopBundle\Storage\FlysystemPublicStorage;
use PrestaShopBundle\Storage\FlysystemStorage;

/**
 * The behavior table of ADR 0026, section 1: one test per row, run against every backend by the
 * subclasses, so that a module tested on the local disk behaves the same on a bucket. The local disk
 * and S3 ones, which need a real disk or a server, are integration tests.
 */
abstract class AbstractStorageContractTestCase extends TestCase
{
    abstract protected function createFilesystem(): FilesystemOperator;

    protected function createStorage(): StorageInterface
    {
        return new FlysystemStorage($this->createFilesystem());
    }

    protected function createPublicStorage(): FlysystemPublicStorage
    {
        return new FlysystemPublicStorage($this->createFilesystem(), ['png', 'svg', 'txt']);
    }

    /**
     * @return iterable<string, array{Closure(StorageInterface): mixed}>
     */
    public static function provideOperationsOnMissingFile(): iterable
    {
        yield 'read' => [fn (StorageInterface $storage) => $storage->read('missing.txt')];
        yield 'readStream' => [fn (StorageInterface $storage) => $storage->readStream('missing.txt')];
        yield 'fileSize' => [fn (StorageInterface $storage) => $storage->fileSize('missing.txt')];
        yield 'mimeType' => [fn (StorageInterface $storage) => $storage->mimeType('missing.txt')];
        yield 'lastModified' => [fn (StorageInterface $storage) => $storage->lastModified('missing.txt')];
        yield 'copy' => [fn (StorageInterface $storage) => $storage->copy('missing.txt', 'copy.txt')];
        yield 'move' => [fn (StorageInterface $storage) => $storage->move('missing.txt', 'moved.txt')];
    }

    /**
     * @dataProvider provideOperationsOnMissingFile
     */
    public function testOperationOnMissingFileThrowsNotFound(Closure $operation): void
    {
        $this->expectException(StorageFileNotFoundException::class);

        $operation($this->createStorage());
    }

    public function testWriteReplacesAnExistingFileAndCreatesParentDirectories(): void
    {
        $storage = $this->createStorage();

        $storage->write('a/b/file.txt', 'first');
        $storage->write('a/b/file.txt', 'second');

        $this->assertSame('second', $storage->read('a/b/file.txt'));
        $this->assertSame(6, $storage->fileSize('a/b/file.txt'));
    }

    public function testWriteStreamReplacesAnExistingFileAndCreatesParentDirectories(): void
    {
        $storage = $this->createStorage();

        $storage->write('a/b/file.txt', 'first');
        $storage->writeStream('a/b/file.txt', $this->stream('second'));

        $stream = $storage->readStream('a/b/file.txt');
        $this->assertSame('second', stream_get_contents($stream));
        fclose($stream);
    }

    public function testCopyAndMoveReplaceAnExistingDestination(): void
    {
        $storage = $this->createStorage();
        $storage->write('source.txt', 'source');
        $storage->write('copy.txt', 'old');
        $storage->write('moved.txt', 'old');

        $storage->copy('source.txt', 'copy.txt');
        $this->assertSame('source', $storage->read('copy.txt'));
        $this->assertTrue($storage->fileExists('source.txt'));

        $storage->move('source.txt', 'moved.txt');
        $this->assertSame('source', $storage->read('moved.txt'));
        $this->assertFalse($storage->fileExists('source.txt'));
    }

    public function testMovingAFileOntoItselfKeepsIt(): void
    {
        $storage = $this->createStorage();
        $storage->write('file.txt', 'content');

        $storage->move('file.txt', './file.txt');

        $this->assertSame('content', $storage->read('file.txt'));
    }

    public function testCopyingAFileOntoItselfKeepsIt(): void
    {
        $storage = $this->createStorage();
        $storage->write('dir/file.txt', 'content');

        $storage->copy('dir/file.txt', 'dir//./file.txt');

        $this->assertSame('content', $storage->read('dir/file.txt'));
    }

    public function testCopyingAMissingFileOntoItselfFails(): void
    {
        $storage = $this->createStorage();

        $this->expectException(StorageFileNotFoundException::class);
        $storage->copy('missing.txt', './missing.txt');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRootPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'slash' => ['/'];
        yield 'dot' => ['./'];
        yield 'dots and slashes' => ['/././/'];
    }

    /**
     * @dataProvider provideRootPaths
     */
    public function testTheRootIsNeverDeleted(string $root): void
    {
        $storage = $this->createStorage();
        $storage->write('directory/file.txt', 'content');

        foreach ([fn () => $storage->deleteDirectory($root), fn () => $storage->delete($root)] as $deletion) {
            try {
                $deletion();
                $this->fail(sprintf('Deleting "%s" should have been refused.', $root));
            } catch (StorageOperationException) {
                $this->assertTrue($storage->fileExists('directory/file.txt'));
            }
        }
    }

    public function testDeletingWhatDoesNotExistDoesNothing(): void
    {
        $storage = $this->createStorage();

        $storage->delete('missing.txt');
        $storage->deleteDirectory('missing');

        $this->assertFalse($storage->fileExists('missing.txt'));
        $this->assertFalse($storage->directoryExists('missing'));
    }

    public function testDeleteDirectoryDeletesItsContent(): void
    {
        $storage = $this->createStorage();
        $storage->write('directory/sub/file.txt', 'content');

        $storage->deleteDirectory('directory');

        $this->assertFalse($storage->fileExists('directory/sub/file.txt'));
        $this->assertFalse($storage->directoryExists('directory'));
    }

    public function testDirectoryExistsAsSoonAsItHoldsAFile(): void
    {
        $storage = $this->createStorage();
        $storage->createDirectory('created');

        $storage->write('directory/file.txt', 'content');

        $this->assertTrue($storage->directoryExists('directory'));
        $this->assertFalse($storage->directoryExists('other'));
    }

    public function testMimeTypeIsDerivedFromTheExtension(): void
    {
        $storage = $this->createStorage();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGBgAAAABQABpfZFQAAAAABJRU5ErkJggg==');
        $storage->write('looks-like-text.txt', $png);
        $storage->write('image.PNG', 'not an image');
        $storage->write('unknown.extension-nobody-uses', 'content');

        $this->assertSame('text/plain', $storage->mimeType('looks-like-text.txt'));
        $this->assertSame('image/png', $storage->mimeType('image.PNG'));
        $this->assertSame('application/octet-stream', $storage->mimeType('unknown.extension-nobody-uses'));
    }

    public function testListFilesReturnsTheFilesOnlyRelativeToTheRoot(): void
    {
        $storage = $this->createStorage();
        $storage->write('root.txt', 'content');
        $storage->write('directory/file.txt', 'content');
        $storage->write('directory/sub/deep.txt', 'content');
        $storage->createDirectory('directory/empty');

        $this->assertEqualsCanonicalizing(['directory/file.txt'], $this->toArray($storage->listFiles('directory')));
        $this->assertEqualsCanonicalizing(
            ['directory/file.txt', 'directory/sub/deep.txt'],
            $this->toArray($storage->listFiles('directory', true))
        );
        $this->assertEqualsCanonicalizing(
            ['root.txt', 'directory/file.txt', 'directory/sub/deep.txt'],
            $this->toArray($storage->listFiles('', true))
        );
        $this->assertSame([], $this->toArray($storage->listFiles('missing', true)));
    }

    /**
     * @return iterable<string, array{Closure(StorageInterface): mixed}>
     */
    public static function provideOperationsLeavingTheRoot(): iterable
    {
        yield 'read' => [fn (StorageInterface $storage) => $storage->read('../outside.txt')];
        yield 'write' => [fn (StorageInterface $storage) => $storage->write('directory/../../outside.txt', 'content')];
        yield 'backslash' => [fn (StorageInterface $storage) => $storage->write('directory\\..\\..\\outside.txt', 'content')];
        yield 'copy' => [fn (StorageInterface $storage) => $storage->copy('file.txt', '../outside.txt')];
        yield 'listFiles' => [fn (StorageInterface $storage) => iterator_to_array($storage->listFiles('..'))];
    }

    /**
     * @dataProvider provideOperationsLeavingTheRoot
     */
    public function testPathLeavingTheRootIsRefused(Closure $operation): void
    {
        $storage = $this->createStorage();
        $storage->write('file.txt', 'content');

        $this->expectException(StorageOperationException::class);

        $operation($storage);
    }

    public function testPublicStorageRefusesFilesThatAreNotOfAStaticType(): void
    {
        $storage = $this->createPublicStorage();
        $storage->write('image.PNG', 'content');
        $storage->write('drawing.svg', '<svg/>');
        $storage->write('photo.1.php-logo.png', 'content');

        $this->assertTrue($storage->fileExists('image.PNG'));
        $this->assertTrue($storage->fileExists('drawing.svg'));
        $this->assertTrue($storage->fileExists('photo.1.php-logo.png'));

        foreach (['page.html', 'script.php', 'no-extension', 'shell.php.png', 'dir/shell.PHTML.jpeg.png'] as $path) {
            try {
                $storage->write($path, 'content');
                $this->fail(sprintf('"%s" should have been refused.', $path));
            } catch (StorageFileTypeNotAllowedException) {
                $this->assertFalse($storage->fileExists($path));
            }
        }

        $this->expectException(StorageFileTypeNotAllowedException::class);
        $storage->copy('image.PNG', 'image.php');
    }

    /**
     * @param iterable<string> $files
     *
     * @return string[]
     */
    private function toArray(iterable $files): array
    {
        return is_array($files) ? $files : iterator_to_array($files, false);
    }

    /**
     * @return resource
     */
    private function stream(string $contents)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }
}

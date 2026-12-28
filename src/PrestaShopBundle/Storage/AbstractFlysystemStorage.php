<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use Closure;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileTypeNotAllowedException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;

/**
 * Storage on top of a Flysystem filesystem. Flysystem never leaks out of it: its exceptions are
 * wrapped, and a missing file is told apart from any other failure, as Flysystem raises the same
 * exception for both.
 *
 * The visibility of the files is left to the filesystem configuration: forcing it on every write
 * would chmod each file on the local disk, failing on files owned by another user, and send an ACL
 * that buckets with ACLs disabled refuse.
 */
abstract class AbstractFlysystemStorage implements StorageInterface
{
    public function __construct(
        protected FilesystemOperator $filesystem,
    ) {
    }

    /**
     * The same storage on another filesystem, with the same rules: used to copy its files to a new backend.
     */
    public function withFilesystem(FilesystemOperator $filesystem): static
    {
        $storage = clone $this;
        $storage->filesystem = $filesystem;

        return $storage;
    }

    /**
     * Flysystem options of a write, which differ between public and private storages.
     *
     * @return array<string, mixed>
     */
    abstract protected function writeConfig(string $path): array;

    /**
     * @throws StorageFileTypeNotAllowedException
     */
    protected function assertWritable(string $path): void
    {
    }

    /**
     * The destination is written again rather than copied by the backend, which keeps the metadata of the
     * source on object storage: its content type and disposition follow its own extension.
     */
    public function copy(string $source, string $destination): void
    {
        $normalizedDestination = $this->normalize($destination);
        // Writing a file onto itself would empty it before reading it
        if ($this->normalize($source) === $normalizedDestination) {
            $this->assertFileExists($source);

            return;
        }
        $this->assertWritable($normalizedDestination);
        $stream = $this->readStream($source);
        try {
            $this->run(
                fn () => $this->filesystem->writeStream($normalizedDestination, $stream, $this->writeConfig($normalizedDestination)),
                'copy file to "%s"',
                $destination
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function createDirectory(string $path): void
    {
        $this->run(fn () => $this->filesystem->createDirectory($this->normalize($path)), 'create directory "%s"', $path);
    }

    public function delete(string $path): void
    {
        $normalizedPath = $this->normalizeBelowRoot($path);
        $this->run(fn () => $this->filesystem->delete($normalizedPath), 'delete file "%s"', $path);
    }

    public function deleteDirectory(string $path): void
    {
        $normalizedPath = $this->normalizeBelowRoot($path);
        $this->run(fn () => $this->filesystem->deleteDirectory($normalizedPath), 'delete directory "%s"', $path);
    }

    public function directoryExists(string $path): bool
    {
        return $this->run(fn () => $this->filesystem->directoryExists($this->normalize($path)), 'check if directory "%s" exists', $path);
    }

    public function fileExists(string $path): bool
    {
        return $this->run(fn () => $this->filesystem->fileExists($this->normalize($path)), 'check if file "%s" exists', $path);
    }

    public function fileSize(string $path): int
    {
        return $this->runOnFile($path, fn () => $this->filesystem->fileSize($this->normalize($path)), 'read the size of file "%s"');
    }

    public function lastModified(string $path): int
    {
        return $this->runOnFile($path, fn () => $this->filesystem->lastModified($this->normalize($path)), 'read the last modification of file "%s"');
    }

    public function listFiles(string $path, bool $recursive = false): iterable
    {
        $directory = $this->normalize($path);

        try {
            foreach ($this->filesystem->listContents($directory, $recursive) as $item) {
                if ($item instanceof StorageAttributes && $item->isFile()) {
                    yield $item->path();
                }
            }
        } catch (FilesystemException $e) {
            throw new StorageOperationException(sprintf('Unable to list the files of "%s".', $path), 0, $e);
        }
    }

    public function mimeType(string $path): string
    {
        if (!$this->fileExists($path)) {
            throw new StorageFileNotFoundException(sprintf('File "%s" does not exist.', $path));
        }

        return StorageFileType::mimeType($path);
    }

    /**
     * A copy then a deletion of the source, for the reason given on copy().
     */
    public function move(string $source, string $destination): void
    {
        if ($this->normalize($source) === $this->normalize($destination)) {
            $this->assertFileExists($source);

            return;
        }
        $this->copy($source, $destination);
        $this->delete($source);
    }

    private function assertFileExists(string $path): void
    {
        if (!$this->fileExists($path)) {
            throw new StorageFileNotFoundException(sprintf('File "%s" does not exist.', $path));
        }
    }

    public function read(string $path): string
    {
        return $this->runOnFile($path, fn () => $this->filesystem->read($this->normalize($path)), 'read file "%s"');
    }

    public function readStream(string $path)
    {
        return $this->runOnFile($path, fn () => $this->filesystem->readStream($this->normalize($path)), 'read file "%s"');
    }

    public function write(string $path, string $contents): void
    {
        $normalizedPath = $this->normalize($path);
        $this->assertWritable($normalizedPath);
        $this->run(fn () => $this->filesystem->write($normalizedPath, $contents, $this->writeConfig($normalizedPath)), 'write file "%s"', $path);
    }

    public function writeStream(string $path, $contents): void
    {
        $normalizedPath = $this->normalize($path);
        $this->assertWritable($normalizedPath);
        $this->run(fn () => $this->filesystem->writeStream($normalizedPath, $contents, $this->writeConfig($normalizedPath)), 'write file "%s"', $path);
    }

    /**
     * @throws StorageOperationException when the path leaves the storage root
     */
    protected function normalize(string $path): string
    {
        $segments = explode('/', str_replace('\\', '/', $path));
        if (str_contains($path, "\0") || in_array('..', $segments, true)) {
            throw new StorageOperationException(sprintf('Path "%s" leaves the storage root.', $path));
        }

        return implode('/', array_filter($segments, fn (string $segment): bool => $segment !== '' && $segment !== '.'));
    }

    /**
     * @throws StorageOperationException when the path is the storage root, so that an empty variable
     *                                   never deletes the whole storage
     */
    private function normalizeBelowRoot(string $path): string
    {
        $normalizedPath = $this->normalize($path);
        if ($normalizedPath === '') {
            throw new StorageOperationException(sprintf('Path "%s" is the storage root, which cannot be deleted.', $path));
        }

        return $normalizedPath;
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     *
     * @throws StorageOperationException
     */
    private function run(Closure $operation, string $description, string $path): mixed
    {
        try {
            return $operation();
        } catch (FilesystemException $e) {
            throw new StorageOperationException(sprintf('Unable to ' . $description . '.', $path), 0, $e);
        }
    }

    /**
     * Runs an operation needing an existing file, telling a missing file apart from another failure.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     *
     * @throws StorageException
     */
    private function runOnFile(string $path, Closure $operation, string $description): mixed
    {
        try {
            return $operation();
        } catch (FilesystemException $e) {
            if (!$this->fileExists($path)) {
                throw new StorageFileNotFoundException(sprintf('File "%s" does not exist.', $path), 0, $e);
            }

            throw new StorageOperationException(sprintf('Unable to ' . $description . '.', $path), 0, $e);
        }
    }
}

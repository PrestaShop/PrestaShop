<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage;

use PrestaShop\PrestaShop\Core\Storage\Exception\StorageException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;

/**
 * Reads and writes the files of one location, which may or may not be on the local disk (ADR 0026).
 *
 * Paths are relative to the storage root and use "/", whatever the backend is; a path leaving the
 * root is refused. The behavior is the same on every backend.
 *
 * This interface is meant to be used, not implemented: a shop reaching another backend provides a
 * Flysystem adapter instead. Implementing it outside the core is not supported, so methods may be
 * added to it in a minor version.
 */
interface StorageInterface
{
    /**
     * Copies a file, replacing the destination when it exists.
     *
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function copy(string $source, string $destination): void;

    /**
     * Does nothing on a backend without real directories, where a directory exists as soon as it
     * holds a file.
     *
     * @throws StorageOperationException
     */
    public function createDirectory(string $path): void;

    /**
     * Deletes a file, and does nothing when it does not exist.
     *
     * @throws StorageOperationException
     */
    public function delete(string $path): void;

    /**
     * Deletes a directory and its content, and does nothing when it does not exist.
     *
     * @throws StorageOperationException
     */
    public function deleteDirectory(string $path): void;

    /**
     * @throws StorageOperationException
     */
    public function directoryExists(string $path): bool;

    /**
     * @throws StorageOperationException
     */
    public function fileExists(string $path): bool;

    /**
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function fileSize(string $path): int;

    /**
     * Timestamp of the last modification.
     *
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function lastModified(string $path): int;

    /**
     * Paths of the files only, relative to the storage root, in no guaranteed order. They are read
     * lazily, so iterate over the result rather than counting it. A missing directory holds no file.
     *
     * @return iterable<string>
     *
     * @throws StorageException
     */
    public function listFiles(string $path, bool $recursive = false): iterable;

    /**
     * Derived from the extension, never detected from the content, so it is the same on every backend.
     *
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function mimeType(string $path): string;

    /**
     * Moves a file, replacing the destination when it exists.
     *
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function move(string $source, string $destination): void;

    /**
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function read(string $path): string;

    /**
     * Reads a file without loading it in memory. The caller closes the stream.
     *
     * @return resource
     *
     * @throws StorageFileNotFoundException
     * @throws StorageOperationException
     */
    public function readStream(string $path);

    /**
     * Creates or replaces a file, creating its missing parent directories.
     *
     * @throws StorageOperationException
     */
    public function write(string $path, string $contents): void;

    /**
     * Creates or replaces a file from a stream, creating its missing parent directories.
     *
     * @param resource $contents
     *
     * @throws StorageOperationException
     */
    public function writeStream(string $path, $contents): void;
}

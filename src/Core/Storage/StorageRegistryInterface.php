<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Storage;

use PrestaShop\PrestaShop\Core\Storage\Exception\UnknownStorageException;

/**
 * Resolves a storage whose name is only known at runtime. Code knowing which storage it needs
 * gets it injected instead, by the name and the type of its argument ($imagesStorage, ...).
 */
interface StorageRegistryInterface
{
    /**
     * @throws UnknownStorageException
     */
    public function get(string $name): StorageInterface;

    /**
     * @return string[]
     */
    public function getNames(): array;

    public function has(string $name): bool;
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use PrestaShop\PrestaShop\Core\Storage\Exception\UnknownStorageException;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;
use PrestaShop\PrestaShop\Core\Storage\StorageRegistryInterface;
use Psr\Container\ContainerInterface;

/**
 * Filled by StorageCollectorPass with every service tagged "prestashop.storage".
 */
final class StorageRegistry implements StorageRegistryInterface
{
    /**
     * @param string[] $names
     */
    public function __construct(
        private readonly ContainerInterface $storages,
        private readonly array $names,
    ) {
    }

    public function get(string $name): StorageInterface
    {
        if (!$this->has($name)) {
            throw new UnknownStorageException(sprintf('Storage "%s" does not exist, the storages are: %s.', $name, implode(', ', $this->names)));
        }

        return $this->storages->get($name);
    }

    public function getNames(): array
    {
        return $this->names;
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->names, true);
    }
}

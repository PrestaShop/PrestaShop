<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\DependencyInjection\Compiler;

use PrestaShop\PrestaShop\Core\Storage\StorageName;
use PrestaShop\PrestaShop\Core\Storage\StorageRegistryInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the services tagged "prestashop.storage" into the storage registry. A module registering
 * a storage of its own prefixes its name with its technical name, and cannot reuse a core name.
 */
final class StorageCollectorPass implements CompilerPassInterface
{
    public const STORAGE_TAG = 'prestashop.storage';

    /**
     * Services of the core storages, the only ones allowed to use a core name.
     */
    private const CORE_SERVICE_PREFIX = 'prestashop.storage.';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(StorageRegistryInterface::class)) {
            return;
        }

        $storages = [];
        foreach ($container->findTaggedServiceIds(self::STORAGE_TAG) as $serviceId => $tags) {
            foreach ($tags as $tag) {
                $name = $tag['storage_name'] ?? null;
                if (!is_string($name) || $name === '') {
                    throw new InvalidArgumentException(sprintf('Service "%s" is tagged "%s" without a "storage_name" attribute.', $serviceId, self::STORAGE_TAG));
                }
                if (in_array($name, StorageName::CORE_NAMES, true) && $serviceId !== self::CORE_SERVICE_PREFIX . $name) {
                    throw new InvalidArgumentException(sprintf('Service "%s" cannot use the name "%s", which belongs to a core storage.', $serviceId, $name));
                }
                if (isset($storages[$name])) {
                    throw new InvalidArgumentException(sprintf('Storage "%s" is declared by both "%s" and "%s".', $name, (string) $storages[$name], $serviceId));
                }

                $storages[$name] = new Reference($serviceId);
            }
        }
        ksort($storages);

        $container
            ->findDefinition(StorageRegistryInterface::class)
            ->setArgument('$storages', ServiceLocatorTagPass::register($container, $storages))
            ->setArgument('$names', array_keys($storages));
    }
}

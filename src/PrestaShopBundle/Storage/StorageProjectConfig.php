<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Optional project file redefining the filesystems of the storages (ADR 0026), loaded by every
 * container after the core definitions. It is not versioned: app/config/storage.yml.dist is.
 */
final class StorageProjectConfig
{
    public const PATH = 'app/config/storage.yml';

    /**
     * The container is rebuilt when the file is created or deleted, not only when it changes.
     */
    public static function load(ContainerBuilder $container, string $projectDir): void
    {
        $path = $projectDir . '/' . self::PATH;
        $container->addResource(new FileExistenceResource($path));
        if (is_file($path)) {
            (new YamlFileLoader($container, new FileLocator(dirname($path))))->load($path);
        }
    }
}

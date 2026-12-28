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
use League\Flysystem\UnableToGeneratePublicUrl;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileTypeNotAllowedException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\PublicStorageInterface;
use PrestaShop\PrestaShop\Core\Storage\PublicUrlGeneratorInterface;

/**
 * Public storage: its files are served as-is, by the web server on the local disk, or by a bucket
 * or a CDN otherwise, where the rules of img/.htaccess and files/.htaccess do not apply. Hence the
 * allow list of static types is checked when writing, and an SVG is sent as an attachment so that
 * opening it directly never runs its scripts.
 *
 * The URL comes from the Flysystem filesystem when it is configured with one ("public_url", or an
 * adapter generating it), and is built from the shop otherwise, which is the case of the local disk.
 * Whether a bucket serves the files is its configuration: a "visibility: public" default of the
 * filesystem, giving each file a public ACL, or a bucket policy when ACLs are disabled.
 */
final class FlysystemPublicStorage extends AbstractFlysystemStorage implements PublicStorageInterface
{
    private ?bool $filesystemHasPublicUrl = null;

    /**
     * @param string[] $allowedExtensions
     * @param Closure(): PublicUrlGeneratorInterface $shopUrlGenerator
     */
    public function __construct(
        FilesystemOperator $filesystem,
        private readonly array $allowedExtensions,
        private readonly string $webPath,
        private readonly Closure $shopUrlGenerator,
    ) {
        parent::__construct($filesystem);
    }

    public function __clone()
    {
        $this->filesystemHasPublicUrl = null;
    }

    public function publicUrl(string $path, ?int $shopId = null): string
    {
        $path = $this->normalize($path);

        if ($this->filesystemHasPublicUrl !== false) {
            try {
                // Flysystem joins the path as is: a "#", "?" or space would break the URL
                $url = $this->filesystem->publicUrl(implode('/', array_map(rawurlencode(...), explode('/', $path))));
                $this->filesystemHasPublicUrl = true;

                return $url;
            } catch (UnableToGeneratePublicUrl $e) {
                if ($this->filesystemHasPublicUrl === true) {
                    throw new StorageOperationException(sprintf('Unable to generate the URL of file "%s".', $path), 0, $e);
                }
                $this->filesystemHasPublicUrl = false;
            } catch (FilesystemException $e) {
                throw new StorageOperationException(sprintf('Unable to generate the URL of file "%s".', $path), 0, $e);
            }
        }

        return ($this->shopUrlGenerator)()->generate($this->webPath, $path, $shopId);
    }

    protected function assertWritable(string $path): void
    {
        if (!in_array(StorageFileType::extension($path), $this->allowedExtensions, true)) {
            throw new StorageFileTypeNotAllowedException(sprintf('File "%s" is not of a static type this public storage accepts.', $path));
        }
    }

    protected function writeConfig(string $path): array
    {
        $config = [
            'ContentType' => StorageFileType::mimeType($path),
        ];
        if (StorageFileType::extension($path) === 'svg') {
            $config['ContentDisposition'] = 'attachment';
        }

        return $config;
    }
}

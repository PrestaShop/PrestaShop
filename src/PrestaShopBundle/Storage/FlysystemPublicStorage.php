<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileTypeNotAllowedException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use PrestaShop\PrestaShop\Core\Storage\PublicStorageInterface;

/**
 * Public storage: its files are served as-is, by the web server on the local disk, or by a bucket
 * or a CDN otherwise, where the rules of img/.htaccess and files/.htaccess do not apply. Hence the
 * allow list of static types is checked when writing, and an SVG is sent as an attachment so that
 * opening it directly never runs its scripts.
 *
 * The URL comes from the Flysystem filesystem: its "public_url" option on a bucket or a CDN, the shop
 * URL on the local disk (ShopFilesystemPublicUrlGenerator). A filesystem without one is an error.
 * Whether a bucket serves the files is its configuration: a "visibility: public" default of the
 * filesystem, giving each file a public ACL, or a bucket policy when ACLs are disabled.
 */
final class FlysystemPublicStorage extends AbstractFlysystemStorage implements PublicStorageInterface
{
    /**
     * Run by a web server mapping a handler to the extension wherever it is in the name, as Apache does
     * with "AddHandler": "x.php.png" would run as PHP
     */
    private const EXECUTABLE_EXTENSIONS = ['asp', 'aspx', 'cgi', 'jsp', 'phar', 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht', 'phtml', 'pl', 'py', 'shtml'];

    /**
     * @param string[] $allowedExtensions
     */
    public function __construct(
        FilesystemOperator $filesystem,
        private readonly array $allowedExtensions,
    ) {
        parent::__construct($filesystem);
    }

    public function publicUrl(string $path, ?int $shopId = null): string
    {
        $path = $this->normalize($path);

        try {
            // Flysystem joins the path as is: a "#", "?" or space would break the URL
            return $this->filesystem->publicUrl(
                implode('/', array_map(rawurlencode(...), explode('/', $path))),
                [ShopFilesystemPublicUrlGenerator::SHOP_ID => $shopId]
            );
        } catch (FilesystemException $e) {
            throw new StorageOperationException(sprintf('Unable to generate the URL of file "%s", is the filesystem of the storage configured with a "public_url"?', $path), 0, $e);
        }
    }

    protected function assertWritable(string $path): void
    {
        if (!in_array(StorageFileType::extension($path), $this->allowedExtensions, true)) {
            throw new StorageFileTypeNotAllowedException(sprintf('File "%s" is not of a static type this public storage accepts.', $path));
        }
        $innerExtensions = array_slice(explode('.', strtolower(basename($path))), 1, -1);
        if (array_intersect($innerExtensions, self::EXECUTABLE_EXTENSIONS)) {
            throw new StorageFileTypeNotAllowedException(sprintf('File "%s" has an executable extension before its own, which a web server may run.', $path));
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

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

/**
 * Private storage: its files are never served directly. On object storage they are written without a
 * public ACL, the default of the adapters, and belong in a bucket nothing reads without credentials.
 */
final class FlysystemStorage extends AbstractFlysystemStorage
{
    protected function writeConfig(string $path): array
    {
        return [
            'ContentType' => StorageFileType::mimeType($path),
        ];
    }
}

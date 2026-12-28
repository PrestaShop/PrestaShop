<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Storage;

use League\MimeTypeDetection\ExtensionMimeTypeDetector;

/**
 * MIME types derived from the extension only, so that they are the same on every backend.
 */
final class StorageFileType
{
    private const DEFAULT_MIME_TYPE = 'application/octet-stream';

    private static ?ExtensionMimeTypeDetector $detector = null;

    public static function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    public static function mimeType(string $path): string
    {
        self::$detector ??= new ExtensionMimeTypeDetector();

        return self::$detector->detectMimeTypeFromPath($path) ?? self::DEFAULT_MIME_TYPE;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Util\File;

use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Lets the browser display a file only when its type cannot run scripts on the shop's domain.
 */
final class ContentDispositionResolver
{
    private const INLINE_MIME_TYPES = [
        'application/pdf',
        'text/plain',
    ];

    private const INLINE_MIME_TYPE_FAMILIES = [
        'audio/',
        'image/',
        'video/',
    ];

    private const ATTACHMENT_MIME_TYPES = [
        'image/svg+xml',
    ];

    public static function resolve(string $mimeType): string
    {
        $mimeType = strtolower(trim(explode(';', $mimeType)[0]));

        if (in_array($mimeType, self::ATTACHMENT_MIME_TYPES, true)) {
            return HeaderUtils::DISPOSITION_ATTACHMENT;
        }

        if (in_array($mimeType, self::INLINE_MIME_TYPES, true)) {
            return HeaderUtils::DISPOSITION_INLINE;
        }

        foreach (self::INLINE_MIME_TYPE_FAMILIES as $family) {
            if (str_starts_with($mimeType, $family)) {
                return HeaderUtils::DISPOSITION_INLINE;
            }
        }

        return HeaderUtils::DISPOSITION_ATTACHMENT;
    }
}

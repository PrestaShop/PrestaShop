<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Http;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\String\UnicodeString;

final class ContentDisposition
{
    private function __construct()
    {
    }

    /**
     * Builds the value of a Content-Disposition header for a file to download, its name encoded as RFC 6266 says:
     * an ASCII fallback for old clients, and the UTF-8 name in filename*.
     */
    public static function attachment(string $fileName): string
    {
        // A file name cannot hold a path
        $fileName = str_replace(['/', '\\'], '_', $fileName);
        $fallback = preg_replace('/[^\x20-\x7e]|[%"]/', '_', (new UnicodeString($fileName))->ascii()->toString());

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName, $fallback);
    }
}

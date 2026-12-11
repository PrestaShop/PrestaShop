<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Order;

use DateTimeInterface;
use InvalidArgumentException;

class OrderReferenceFormat
{
    public const DEFAULT_FORMAT = 'LLLLLLLLL';
    public const MAX_LENGTH = 255;

    /** Checks the tokens, total length and number of random characters in the format. */
    public static function isValid(string $format): bool
    {
        return strlen($format) <= self::MAX_LENGTH
            && substr_count($format, 'N') + substr_count($format, 'L') >= 4
            && preg_match('/\A(?:YY|MM|DD|[0-9NL])+\z/', $format) === 1;
    }

    /** Generates one candidate reference for the given shop date. */
    public static function generate(string $format, DateTimeInterface $date): string
    {
        if (!self::isValid($format)) {
            throw new InvalidArgumentException('Invalid order reference format.');
        }

        // Read the longest date tokens first so a four-digit year is expanded once.
        preg_match_all('/YYYY|YY|MM|DD|[0-9NL]/', $format, $tokens);
        $reference = '';

        // Generate each random character independently and copy fixed digits as written.
        foreach ($tokens[0] as $position => $token) {
            $reference .= match ($token) {
                'YYYY' => $date->format('Y'),
                'YY' => $date->format('y'),
                'MM' => $date->format('m'),
                'DD' => $date->format('d'),
                'N' => (string) random_int($position === 0 ? 1 : 0, 9),
                'L' => chr(random_int(ord('A'), ord('Z'))),
                default => $token,
            };
        }

        return $reference;
    }
}

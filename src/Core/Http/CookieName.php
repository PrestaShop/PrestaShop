<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Http;

final class CookieName
{
    /** Change only when the shop cookie payload becomes incompatible. */
    private const SHOP_COOKIE_FORMAT = 'shop-cookie-v1:';

    /** Released version families that used the PrestaShop version in the cookie name. */
    private const LEGACY_LAST_PATCH = [
        '1.7.0' => 6,
        '1.7.1' => 2,
        '1.7.2' => 5,
        '1.7.3' => 4,
        '1.7.4' => 4,
        '1.7.5' => 2,
        '1.7.6' => 9,
        '1.7.7' => 8,
        '1.7.8' => 11,
        '8.0' => 5,
        '8.1' => 7,
        '8.2' => 9,
        '9.0' => 3,
        '9.1' => 5,
        '9.2' => 1,
    ];

    public static function forContext(string $name, string $domain, bool $standalone): string
    {
        $namespace = $standalone ? '' : (self::isShopCookie($name) ? self::SHOP_COOKIE_FORMAT : _PS_VERSION_);

        return self::hash($namespace, $name, $domain);
    }

    public static function isShopCookie(string $name): bool
    {
        return $name === 'psAdmin' || preg_match('/\Aps-sg?[0-9]+\z/', $name) === 1;
    }

    /**
     * @param array<string, mixed> $requestCookies
     *
     * @return iterable<string>
     */
    public static function legacyNamesInRequest(string $name, string $domain, array $requestCookies): iterable
    {
        foreach (self::LEGACY_LAST_PATCH as $series => $lastPatch) {
            for ($patch = 0; $patch <= $lastPatch; ++$patch) {
                $version = $series . '.' . $patch;
                $legacyName = self::hash($version, $name, $domain);
                if ($version !== _PS_VERSION_ && isset($requestCookies[$legacyName])) {
                    yield $legacyName;
                }
            }
        }

        $legacyName = self::hash(_PS_VERSION_, $name, $domain);
        if (isset($requestCookies[$legacyName])) {
            yield $legacyName;
        }
    }

    private static function hash(string $namespace, string $name, string $domain): string
    {
        return 'PrestaShop-' . md5($namespace . $name . $domain);
    }
}

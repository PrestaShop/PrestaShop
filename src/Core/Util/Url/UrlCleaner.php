<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Util\Url;

class UrlCleaner
{
    public static function cleanUrl(string $url, array $removedParams): string
    {
        $parsedUrl = parse_url($url);
        if ($parsedUrl === false) {
            return '';
        }

        $parameters = [];
        if (isset($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $parameters);
        }

        foreach ($removedParams as $removedParam) {
            unset($parameters[$removedParam]);
        }

        $valuelessKeys = [];
        if (isset($parsedUrl['query']) && in_array('', $parameters, true)) {
            $valuelessKeys = self::extractValuelessKeys($parsedUrl['query']);
        }

        // Finally rebuild url with cleaned query parameters
        $parsedUrl['query'] = implode('&', self::buildQuerySegments($parameters, $valuelessKeys));

        return http_build_url($parsedUrl);
    }

    /**
     * Identify top-level parameter keys whose final occurrence in the raw query had no "=" sign,
     * so empty parameters without a defined value remain valueless (?action&otherAction).
     *
     * @return array<int|string, true>
     */
    private static function extractValuelessKeys(string $rawQuery): array
    {
        $valuelessKeys = [];

        foreach (explode('&', $rawQuery) as $rawSegment) {
            if ($rawSegment === '') {
                continue;
            }

            $hasEquals = str_contains($rawSegment, '=');
            $segmentParams = [];
            parse_str($rawSegment, $segmentParams);
            $segmentKey = array_key_first($segmentParams);
            if ($segmentKey === null) {
                continue;
            }

            if (!$hasEquals && $segmentParams[$segmentKey] === '') {
                $valuelessKeys[$segmentKey] = true;
            } else {
                unset($valuelessKeys[$segmentKey]);
            }
        }

        return $valuelessKeys;
    }

    /**
     * Build RFC 3986-encoded query segments while keeping structural array brackets unescaped
     * in parameter names and preserving top-level valueless parameters without a trailing "=".
     *
     * @param array<int|string, mixed> $parameters
     * @param array<int|string, true> $valuelessKeys
     *
     * @return string[]
     */
    private static function buildQuerySegments(array $parameters, array $valuelessKeys, string $prefix = ''): array
    {
        $segments = [];

        foreach ($parameters as $key => $value) {
            $encodedKey = rawurlencode((string) $key);
            $paramName = $prefix === '' ? $encodedKey : $prefix . '[' . $encodedKey . ']';

            if (is_array($value)) {
                foreach (self::buildQuerySegments($value, [], $paramName) as $segment) {
                    $segments[] = $segment;
                }
                continue;
            }

            if ($value === '' && $prefix === '' && isset($valuelessKeys[$key])) {
                $segments[] = $paramName;
                continue;
            }

            $segments[] = $paramName . '=' . rawurlencode((string) $value);
        }

        return $segments;
    }
}

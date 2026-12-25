<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Security;

use HTMLPurifier_AttrDef;
use HTMLPurifier_AttrDef_URI;
use HTMLPurifier_Config;
use HTMLPurifier_Context;

/**
 * HTML Purifier definition of the srcset attribute of img and source: a comma-separated list of image
 * candidates, each one a URL optionally followed by a width (480w) or a pixel density (2x).
 *
 * HTML Purifier ships no definition for it. Every URL goes through the definition used for the src attribute
 * of img, so srcset accepts no URL that src would refuse and follows the same URI.* settings. One invalid
 * candidate removes the whole attribute: the image then shows its src, as it does in a browser without srcset
 * support, instead of a list its author did not write.
 */
final class SrcsetAttributeDefinition extends HTMLPurifier_AttrDef
{
    /**
     * Authors write a handful of candidates; a longer list is a mistake or an attempt to keep the parser busy.
     */
    private const MAX_CANDIDATES = 32;

    private const ASCII_WHITESPACE = " \t\n\r\f";

    /**
     * @param string $string
     * @param HTMLPurifier_Config $config
     * @param HTMLPurifier_Context $context
     *
     * @return bool|string the list written as "url descriptor, url descriptor", or false when it is invalid
     */
    public function validate($string, $config, $context)
    {
        $candidates = $this->split($this->parseCDATA((string) $string));
        if ($candidates === [] || count($candidates) > self::MAX_CANDIDATES) {
            return false;
        }

        // The definition of img's src: the URL of a resource that is embedded in the page.
        $uriDefinition = new HTMLPurifier_AttrDef_URI(true);
        $validCandidates = [];
        foreach ($candidates as [$url, $descriptor]) {
            if (!preg_match('/^(?:[1-9][0-9]{0,5}w|[0-9]{1,2}(?:\.[0-9]{1,3})?x)?$/D', $descriptor)) {
                return false;
            }
            $validUrl = $uriDefinition->validate($url, $config, $context);
            // Refused (javascript:), or nothing left of it (http://).
            if ($validUrl === false || $validUrl === '') {
                return false;
            }
            $validCandidates[] = $descriptor === '' ? $validUrl : $validUrl . ' ' . $descriptor;
        }

        return implode(', ', $validCandidates);
    }

    /**
     * Splits the list the way a browser does: a URL runs to the next white space, its descriptor to the next
     * comma. A URL may therefore contain commas, but not end with one.
     *
     * @return list<array{string, string}> URL and descriptor of every candidate
     */
    private function split(string $list): array
    {
        $candidates = [];
        $length = strlen($list);
        $position = 0;
        while (true) {
            $position += strspn($list, self::ASCII_WHITESPACE . ',', $position);
            if ($position >= $length) {
                break;
            }
            $size = strcspn($list, self::ASCII_WHITESPACE, $position);
            $url = substr($list, $position, $size);
            $position += $size;
            $descriptor = '';
            if (str_ends_with($url, ',')) {
                $url = rtrim($url, ',');
            } else {
                $size = strcspn($list, ',', $position);
                $descriptor = trim(substr($list, $position, $size), self::ASCII_WHITESPACE);
                $position += $size;
            }
            $candidates[] = [$url, $descriptor];
        }

        return $candidates;
    }
}

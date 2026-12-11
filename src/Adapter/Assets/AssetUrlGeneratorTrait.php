<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Adapter\Assets;

use Tools as ToolsLegacy;

trait AssetUrlGeneratorTrait
{
    /**
     * @var string
     */
    protected $fqdn;

    /**
     * Keep in sync with Media::replaceRootDirByBaseUri().
     *
     * @param string $fullPath
     *
     * @return string
     */
    protected function getUriFromPath($fullPath)
    {
        $rootDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $this->configuration->get('_PS_ROOT_DIR_')), '/\\');
        $baseUri = rtrim((string) $this->configuration->get('__PS_BASE_URI__'), '/') . '/';

        if ($rootDir === '') {
            // The root directory is the filesystem root: every absolute path is inside it,
            // so a path already starting with the base URI is considered as a URI
            return strpos($fullPath, $baseUri) === 0 ? $fullPath : $baseUri . ltrim($fullPath, '/\\');
        }

        // Only strip the root directory when it prefixes the path on a directory boundary:
        // with a short root such as /app, a str_replace would also alter /app/modules/foo/views/js/app.js
        if (strpos($fullPath, $rootDir) !== 0 || !in_array(substr($fullPath, strlen($rootDir), 1), ['/', '\\'], true)) {
            return $fullPath;
        }

        return $baseUri . ltrim(substr($fullPath, strlen($rootDir)), '/\\');
    }

    /**
     * @param string $fullUri
     *
     * @return string
     */
    protected function getPathFromUri($fullUri)
    {
        if ('' !== ($trimmedUri = rtrim($this->configuration->get('__PS_BASE_URI__'), '/'))) {
            return $this->configuration->get('_PS_ROOT_DIR_') . preg_replace('#' . preg_quote($trimmedUri) . '#', '', $fullUri, 1);
        }

        return $this->configuration->get('_PS_ROOT_DIR_') . $fullUri;
    }

    /**
     * @return string
     */
    protected function getFQDN()
    {
        if (null === $this->fqdn) {
            if ($this->configuration->get('PS_SSL_ENABLED') && ToolsLegacy::usingSecureMode()) {
                $this->fqdn = $this->configuration->get('_PS_BASE_URL_SSL_');
            } else {
                $this->fqdn = $this->configuration->get('_PS_BASE_URL_');
            }
        }

        return $this->fqdn;
    }
}

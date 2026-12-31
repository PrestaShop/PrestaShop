<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Debug;

/**
 * Reads and changes the _PS_DISABLE_OVERRIDES_ constant.
 *
 * The autoloader needs this value before the database is available, so it is stored in the defines files.
 *
 * @internal
 */
class OverridesSwitch
{
    private const PATTERN = '/define\(\'_PS_DISABLE_OVERRIDES_\', (true|false)\);/i';

    public function __construct(private readonly string $configDirectory)
    {
    }

    public function areOverridesDisabled(): bool
    {
        $file = $this->findFile();

        return $file !== null && $this->readValue($file) === true;
    }

    /**
     * @return bool Whether the value is saved
     */
    public function disableOverrides(bool $disable): bool
    {
        $file = $this->findFile();
        if ($file === null) {
            return false;
        }

        if ($this->readValue($file) === $disable) {
            return true;
        }

        $content = preg_replace(
            self::PATTERN,
            sprintf("define('_PS_DISABLE_OVERRIDES_', %s);", $disable ? 'true' : 'false'),
            file_get_contents($file)
        );
        if (!@file_put_contents($file, $content)) {
            return false;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }

        return true;
    }

    /**
     * The custom file is loaded first, so it takes precedence when it defines the constant.
     */
    private function findFile(): ?string
    {
        foreach (['defines_custom.inc.php', 'defines.inc.php'] as $name) {
            $file = $this->configDirectory . '/' . $name;
            if (is_readable($file) && $this->readValue($file) !== null) {
                return $file;
            }
        }

        return null;
    }

    private function readValue(string $file): ?bool
    {
        // Comments are stripped, so that a commented definition is ignored
        if (!preg_match(self::PATTERN, php_strip_whitespace($file), $matches)) {
            return null;
        }

        return strtolower($matches[1]) === 'true';
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Module;

use JsonException;
use PrestaShop\PrestaShop\Core\Module\Exception\FrozenModuleConfigurationException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Reads and writes app/config/frozen_modules.json, the project file listing the modules whose files must never be
 * replaced (upgrade, archive upload). The file lives outside modules/ so it is deployed with the project configuration,
 * and it is plain JSON so tools running on another PrestaShop version (Update Assistant) can read it without the core.
 */
final class FrozenModuleRegistry
{
    public const FILE_PATH = 'app/config/frozen_modules.json';

    private const MODULE_NAME_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    private readonly string $filePath;

    private readonly Filesystem $filesystem;

    /** @var array<string, mixed>|null */
    private ?array $content = null;

    /** @var array<string, true> */
    private array $replaceableInCurrentProcess = [];

    public function __construct(string $projectDir)
    {
        $this->filePath = rtrim($projectDir, '/\\') . '/' . self::FILE_PATH;
        $this->filesystem = new Filesystem();
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function isFrozen(string $moduleName): bool
    {
        return !isset($this->replaceableInCurrentProcess[$moduleName])
            && in_array($moduleName, $this->getFrozenModules(), true);
    }

    /**
     * For an archive the user gave explicitly (prestashop:module --from-zip): the module stays listed in the file,
     * so it is still frozen for every other process.
     */
    public function allowReplacementInCurrentProcess(string $moduleName): void
    {
        $this->replaceableInCurrentProcess[$moduleName] = true;
    }

    /**
     * @return string[] sorted technical names
     */
    public function getFrozenModules(): array
    {
        return $this->getContent()['modules'];
    }

    /**
     * @param string[] $moduleNames
     */
    public function freeze(array $moduleNames): void
    {
        $this->assertValidModuleNames($moduleNames);
        $this->saveModules(array_merge($this->getFrozenModules(), $moduleNames));
    }

    /**
     * @param string[] $moduleNames
     */
    public function unfreeze(array $moduleNames): void
    {
        $this->saveModules(array_diff($this->getFrozenModules(), $moduleNames));
    }

    /**
     * @return array{modules: string[]}&array<string, mixed>
     */
    private function getContent(): array
    {
        if ($this->content !== null) {
            return $this->content;
        }

        if (!is_file($this->filePath)) {
            return $this->content = ['modules' => []];
        }

        $json = file_get_contents($this->filePath);
        try {
            $content = $json === false ? null : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $content = null;
        }

        if (!is_array($content) || !is_array($content['modules'] ?? [])) {
            throw new FrozenModuleConfigurationException(sprintf('%s must be a JSON object with a "modules" list of module names.', $this->filePath));
        }

        $modules = array_values($content['modules'] ?? []);
        $this->assertValidModuleNames($modules);
        $content['modules'] = $modules;

        return $this->content = $content;
    }

    /**
     * @param string[] $moduleNames
     */
    private function saveModules(array $moduleNames): void
    {
        $modules = array_values(array_unique($moduleNames));
        sort($modules);

        $content = $this->getContent();
        $content['modules'] = $modules;

        $this->filesystem->dumpFile(
            $this->filePath,
            json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
        );
        $this->content = $content;
    }

    /**
     * @param mixed[] $moduleNames
     */
    private function assertValidModuleNames(array $moduleNames): void
    {
        foreach ($moduleNames as $name) {
            if (!is_string($name) || !preg_match(self::MODULE_NAME_PATTERN, $name)) {
                throw new FrozenModuleConfigurationException(sprintf('"%s" is not a valid module name.', is_scalar($name) ? $name : gettype($name)));
            }
        }
    }
}

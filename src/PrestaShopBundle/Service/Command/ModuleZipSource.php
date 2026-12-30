<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Service\Command;

use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\ZipSourceHandler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

final class ModuleZipSource
{
    // Modules hooked here may download the module from another source (Addons, distribution API...)
    private const MODULE_SOURCE_HOOKS = [
        'actionBeforeInstallModule',
        'actionBeforeUpgradeModule',
    ];

    public function __construct(
        private readonly ZipSourceHandler $zipSourceHandler,
        private readonly HttpClientInterface $httpClient,
        private readonly HookManager $hookManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Returns the local path of a zip archive containing the module, the only source the action may use.
     *
     * @throws ModuleErrorException
     */
    public function prepare(string $zipSource, string $moduleName): string
    {
        $isRemote = self::isRemote($zipSource);
        $zipPath = $isRemote ? $this->downloadZip($zipSource) : $this->getLocalZipPath($zipSource);

        try {
            if (!$this->zipSourceHandler->canHandle($zipPath)) {
                throw new ModuleErrorException($this->translator->trans('This file does not seem to be a valid module zip', [], 'Admin.Modules.Notification'));
            }

            $zipModuleName = $this->zipSourceHandler->getModuleName($zipPath);
            if ($zipModuleName !== $moduleName) {
                throw new ModuleErrorException($this->translator->trans(
                    'The zip archive contains the module %zip_module%, not %module%.',
                    ['%zip_module%' => $zipModuleName, '%module%' => $moduleName],
                    'Admin.Modules.Notification'
                ));
            }
            foreach (self::MODULE_SOURCE_HOOKS as $hookName) {
                foreach ($this->hookManager->getHookedModuleIds($hookName) as $moduleId) {
                    $this->hookManager->disableHooksForModule($moduleId);
                }
            }
        } catch (Throwable $e) {
            self::cleanup($zipSource, $zipPath);

            throw $e;
        }

        return $zipPath;
    }

    public static function cleanup(?string $zipSource, ?string $zipPath): void
    {
        if ($zipSource !== null && $zipPath !== null && self::isRemote($zipSource)) {
            (new Filesystem())->remove($zipPath);
        }
    }

    private static function isRemote(string $zipSource): bool
    {
        return preg_match('#^https?://#i', $zipSource) === 1;
    }

    /**
     * @throws ModuleErrorException
     */
    private function getLocalZipPath(string $zipSource): string
    {
        // A stream wrapper (phar://, ftp://...) is not a file on disk
        if (str_contains($zipSource, '://') || !is_file($zipSource) || !is_readable($zipSource)) {
            throw new ModuleErrorException($this->translator->trans(
                'Cannot read the zip archive %path%.',
                ['%path%' => $zipSource],
                'Admin.Modules.Notification'
            ));
        }

        return $zipSource;
    }

    /**
     * @throws ModuleErrorException
     */
    private function downloadZip(string $url): string
    {
        $filesystem = new Filesystem();
        $zipPath = $filesystem->tempnam(sys_get_temp_dir(), 'ps_module_', '.zip');

        try {
            $filesystem->dumpFile($zipPath, $this->httpClient->request('GET', $url)->getContent());
        } catch (Throwable $e) {
            $filesystem->remove($zipPath);
            if (!$e instanceof HttpClientExceptionInterface) {
                throw $e;
            }

            throw new ModuleErrorException($this->translator->trans(
                'Cannot download the zip archive %url%. %error%',
                ['%url%' => $url, '%error%' => $e->getMessage()],
                'Admin.Modules.Notification'
            ), 0, $e);
        }

        return $zipPath;
    }
}

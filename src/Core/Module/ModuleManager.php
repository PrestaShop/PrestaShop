<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Module;

use Exception;
use Language as LegacyLanguage;
use Module as LegacyModule;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\ModuleDataProvider;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\FrozenModuleException;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\SourceHandlerFactory;
use PrestaShopBundle\Entity\Repository\LangRepository;
use PrestaShopBundle\Event\ModuleManagementEvent;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Validate as LegacyValidate;

/**
 * Responsible for handling all actions with modules.
 *
 * If you want to refactor this in the future and searching for usage of some methods,
 * beware that they are called magically from ModuleController::moduleAction method.
 */
class ModuleManager implements ModuleManagerInterface
{
    /** @var Filesystem */
    private $filesystem;

    private readonly FrozenModuleRegistry $frozenModuleRegistry;

    public function __construct(
        private readonly ModuleRepository $moduleRepository,
        private readonly ModuleDataProvider $moduleDataProvider,
        private readonly AdminModuleDataProvider $adminModuleDataProvider,
        private readonly SourceHandlerFactory $sourceFactory,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly HookManager $hookManager,
        private readonly string $modulesDir,
        private readonly XliffFileLoader $xliffFileLoader,
        private readonly ?LangRepository $languageRepository = null,
        ?FrozenModuleRegistry $frozenModuleRegistry = null,
    ) {
        $this->filesystem = new Filesystem();
        $this->frozenModuleRegistry = $frozenModuleRegistry ?? new FrozenModuleRegistry(_PS_ROOT_DIR_);
    }

    public function upload(string $source): string
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to upload modules.',
                [],
                'Admin.Modules.Notification'
            ));
        }

        $handler = $this->sourceFactory->getHandler($source);
        $moduleName = $handler->getModuleName($source);
        if ($moduleName !== null) {
            $this->assertIsNotFrozen($moduleName);
        }
        $handler->handle($source);
        $module = $this->moduleRepository->getModule($moduleName);
        $this->dispatch(ModuleManagementEvent::UPLOAD, $module);

        return $moduleName;
    }

    public function install(string $name, $source = null): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to install modules.',
                [],
                'Admin.Modules.Notification'
            ));
        }

        if ($this->isInstalled($name)) {
            return $this->upgrade($name, $source);
        }

        if ($source !== null) {
            // Nothing to protect while the frozen module is not on disk yet
            if ($this->moduleDataProvider->isOnDisk($name)) {
                $this->assertIsNotFrozen($name);
            }
            $handler = $this->sourceFactory->getHandler($source);
            $handler->handle($source);
        }

        $this->updateTranslatorCatalogues($name);

        $this->hookManager->exec('actionBeforeInstallModule', ['moduleName' => $name, 'source' => $source]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $installed = $module->onInstall();
        if ($installed) {
            // Only trigger install event if install has succeeded otherwise it could automatically add tabs linked to a
            // module not installed (@see ModuleTabManagementSubscriber) or other unwanted automatic actions.
            $this->dispatch(ModuleManagementEvent::INSTALL, $module);
        }

        return $installed;
    }

    public function postInstall(string $name): bool
    {
        if (!$this->isInstalled($name)) {
            return false;
        }

        if (!$this->moduleDataProvider->isOnDisk($name)) {
            return false;
        }

        $this->hookManager->exec('actionBeforePostInstallModule', ['moduleName' => $name]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $result = $module->onPostInstall();

        $this->dispatch(ModuleManagementEvent::POST_INSTALL, $module);

        return $result;
    }

    public function uninstall(string $name, bool $deleteFiles = false): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__, $name)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to uninstall the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        $this->assertIsInstalled($name);

        $this->hookManager->exec('actionBeforeUninstallModule', ['moduleName' => $name]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $uninstalled = $module->onUninstall();

        if (!$uninstalled) {
            return false;
        }

        if ($deleteFiles && $path = $this->moduleRepository->getModulePath($name)) {
            $this->filesystem->remove($path);
            $this->dispatch(ModuleManagementEvent::DELETE, $module);
        }

        $this->dispatch(ModuleManagementEvent::UNINSTALL, $module);

        return $uninstalled;
    }

    public function delete(string $name): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__, $name)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to delete the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $path = $this->moduleRepository->getModulePath($name);
        $this->filesystem->remove($path);

        $this->dispatch(ModuleManagementEvent::DELETE, $module);

        return true;
    }

    public function upgrade(string $name, $source = null): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__, $name)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to update the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        // Before the source is extracted: a check at actionBeforeUpgradeModule would come after the files are replaced
        $this->assertIsNotFrozen($name);
        $this->assertIsInstalled($name);

        if ($source !== null) {
            $handler = $this->sourceFactory->getHandler($source);
            $handler->handle($source);
        }

        $this->hookManager->disableHooksForModule($this->moduleDataProvider->getModuleIdByName($name));

        $this->hookManager->exec('actionBeforeUpgradeModule', ['moduleName' => $name, 'source' => $source]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $upgraded = $this->upgradeMigration($name) && $module->onUpgrade($module->get('version'));

        $this->dispatch(ModuleManagementEvent::UPGRADE, $module);

        return $upgraded;
    }

    public function enable(string $name): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__, $name)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to enable the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        $this->assertIsInstalled($name);

        $this->hookManager->exec('actionBeforeEnableModule', ['moduleName' => $name]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $enabled = $module->onEnable();
        $this->dispatch(ModuleManagementEvent::ENABLE, $module);

        return $enabled;
    }

    public function disable(string $name): bool
    {
        if (!$this->adminModuleDataProvider->isAllowedAccess(__FUNCTION__, $name)) {
            throw new Exception($this->translator->trans(
                'You are not allowed to disable the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        $this->assertIsInstalled($name);

        $this->hookManager->exec('actionBeforeDisableModule', ['moduleName' => $name]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        $disabled = $module->onDisable();
        $this->dispatch(ModuleManagementEvent::DISABLE, $module);

        return $disabled;
    }

    public function reset(string $name, bool $keepData = false): bool
    {
        if (
            !$this->adminModuleDataProvider->isAllowedAccess('install')
            || !$this->adminModuleDataProvider->isAllowedAccess('uninstall', $name)
        ) {
            throw new Exception($this->translator->trans(
                'You are not allowed to reset the module %module%.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }

        $this->assertIsInstalled($name);

        $this->hookManager->exec('actionBeforeResetModule', ['moduleName' => $name]);

        $module = $this->moduleRepository->getModule($name);
        $this->dispatchPreAction($module);

        if ($keepData && method_exists($module->getInstance(), 'reset')) {
            $reset = $module->onReset();
            $this->dispatch(ModuleManagementEvent::RESET, $module);
        } else {
            $reset = $this->uninstall($name) && $this->install($name);
        }

        return $reset;
    }

    public function isInstalled(string $name): bool
    {
        return $this->moduleDataProvider->isInstalled($name);
    }

    public function isInstalledAndActive(string $name): bool
    {
        return $this->moduleDataProvider->isInstalledAndActive($name);
    }

    public function isEnabled(string $name): bool
    {
        return $this->moduleDataProvider->isEnabled($name);
    }

    public function isOnDisk(string $name): bool
    {
        return $this->moduleDataProvider->isOnDisk($name);
    }

    public function getError(string $name): string
    {
        $module = $this->moduleRepository->getModule($name);
        if ($module->hasValidInstance()) {
            $errors = array_filter($module->getInstance()->getErrors());
            if (empty($errors)) {
                $error = $this->translator->trans(
                    'Unfortunately, the module %module% did not return additional details.',
                    ['%module%' => $name],
                    'Admin.Modules.Notification'
                );
            } else {
                $error = implode(', ', $errors);
            }
        } else {
            $error = $this->translator->trans(
                'The module %module% is invalid and cannot be loaded.',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            );

            $validityErrors = [];
            if (!LegacyValidate::isModuleName($name)) {
                $validityErrors[] = $name . ' module name is invalid';
            } else {
                try {
                    LegacyModule::getInstanceByName($name);
                } catch (Throwable $e) {
                    $validityErrors[] = $e->getMessage();
                }
            }

            if (!empty($validityErrors)) {
                $error .= ' Errors details: ' . implode(', ', $validityErrors);
            }
        }

        return $error;
    }

    /**
     * Load the module catalog in the translator (initial load only includes modules present at the beginning of the process,
     * so we manually add it in case the module has just been uploaded)
     *
     * @param string $moduleName
     *
     * @return void
     */
    protected function updateTranslatorCatalogues(string $moduleName): void
    {
        if ($this->translator instanceof TranslatorBagInterface) {
            $translationFolder = $this->modulesDir . DIRECTORY_SEPARATOR . $moduleName . DIRECTORY_SEPARATOR . 'translations';
            if (is_dir($translationFolder)) {
                foreach ($this->getInstalledLocales() as $locale) {
                    $catalogue = $this->translator->getCatalogue($locale);
                    $languageFolder = $translationFolder . DIRECTORY_SEPARATOR . $locale;
                    if (!is_dir($languageFolder)) {
                        continue;
                    }

                    $finder = new Finder();
                    foreach ($finder->files()->in($languageFolder) as $xlfFile) {
                        $fileParts = explode('.', $xlfFile->getFilename());
                        if (count($fileParts) === 3 && $fileParts[count($fileParts) - 1] === 'xlf') {
                            $catalogueDomain = $fileParts[0];
                            $catalogue->addCatalogue($this->xliffFileLoader->load($xlfFile->getRealPath(), $locale, $catalogueDomain));
                        }
                    }
                }
            }
        }
    }

    private function getInstalledLocales(): array
    {
        if ($this->languageRepository) {
            $languages = $this->languageRepository->getMapping();
        } else {
            $languages = LegacyLanguage::getLanguages(false);
        }

        return array_map(function (array $language) {
            return $language['locale'];
        }, $languages);
    }

    protected function upgradeMigration(string $name): bool
    {
        $legacyInstance = LegacyModule::getInstanceByName($name);
        if (!$legacyInstance) {
            return false;
        }

        $databaseData = $this->moduleDataProvider->findByName($name);
        if (empty($databaseData['installed'])) {
            return false;
        }

        $module = new stdClass();
        $module->name = $legacyInstance->name;
        $module->installed = true;
        $module->database_version = $databaseData['version'];
        $module->version = LegacyModule::getModuleVersion($legacyInstance);

        if (LegacyModule::initUpgradeModule($module)) {
            $legacyInstance->runUpgradeModule();

            LegacyModule::upgradeModuleVersion($name, $module->version);

            return !count($legacyInstance->getErrors());
        }

        return true;
    }

    private function assertIsInstalled(string $name): void
    {
        if (!$this->isInstalled($name)) {
            throw new Exception($this->translator->trans(
                'The module %module% must be installed first',
                ['%module%' => $name],
                'Admin.Modules.Notification'
            ));
        }
    }

    private function assertIsNotFrozen(string $name): void
    {
        if ($this->frozenModuleRegistry->isFrozen($name)) {
            throw new FrozenModuleException($this->translator->trans(
                'The module %module% is frozen: it cannot be upgraded or replaced. Remove it from %file%, or run prestashop:module:unfreeze %module%, to update it.',
                ['%module%' => $name, '%file%' => FrozenModuleRegistry::FILE_PATH],
                'Admin.Modules.Notification'
            ));
        }
    }

    private function dispatch(string $event, ModuleInterface $module): void
    {
        $this->eventDispatcher->dispatch(new ModuleManagementEvent($module), $event);
    }

    /**
     * Before any action we dispatch this event, it allows the event to know a module action is undergoing, this
     * way even if it fails and the actual action event is not triggered (they are only triggered after success),
     * we can still clear the cache which can prevent some failure after an installation failed for example.
     *
     * @param ModuleInterface $module
     *
     * @return void
     */
    private function dispatchPreAction(ModuleInterface $module): void
    {
        $this->eventDispatcher->dispatch(new ModuleManagementEvent($module), ModuleManagementEvent::PRE_ACTION);
    }
}

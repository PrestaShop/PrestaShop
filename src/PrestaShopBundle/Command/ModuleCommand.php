<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Command;

use Employee;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\HookManager;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Module\Configuration\ModuleSelfConfigurator;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Module\Query\GetModuleInfos;
use PrestaShop\PrestaShop\Core\Domain\Module\QueryResult\ModuleInfos;
use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\ZipSourceHandler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\FormatterHelper;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ModuleCommand extends Command
{
    private $allowedActions = [
        'install',
        'uninstall',
        'enable',
        'disable',
        'reset',
        'upgrade',
        'configure',
        'delete',
        'status',
    ];

    private const ZIP_ACTIONS = [
        'install',
        'upgrade',
    ];

    // Modules hooked here may download the module from another source (Addons, distribution API...)
    private const MODULE_SOURCE_HOOKS = [
        'actionBeforeInstallModule',
        'actionBeforeUpgradeModule',
    ];

    /**
     * @var InputInterface
     */
    protected $input;

    /**
     * @var OutputInterface
     */
    protected $output;

    private readonly FrozenModuleRegistry $frozenModuleRegistry;

    public function __construct(
        protected readonly TranslatorInterface $translator,
        protected readonly LegacyContext $context,
        protected readonly ModuleSelfConfigurator $moduleSelfConfigurator,
        protected readonly ModuleManager $moduleManager,
        protected readonly ContextBuilderPreparer $contextBuilderPreparer,
        protected readonly Configuration $configuration,
        protected readonly CommandBusInterface $queryBus,
        protected readonly ZipSourceHandler $zipSourceHandler,
        protected readonly HttpClientInterface $httpClient,
        protected readonly HookManager $hookManager,
        ?FrozenModuleRegistry $frozenModuleRegistry = null,
    ) {
        parent::__construct();
        $this->frozenModuleRegistry = $frozenModuleRegistry ?? new FrozenModuleRegistry(_PS_ROOT_DIR_);
    }

    protected function configure()
    {
        $this
            ->setName('prestashop:module')
            ->setDescription('Manage your modules via command line')
            ->addArgument('action', InputArgument::REQUIRED, sprintf('Action to execute (Allowed actions: %s).', implode(' / ', $this->allowedActions)))
            ->addArgument('module name', InputArgument::REQUIRED, 'Module on which the action will be executed')
            ->addArgument('file path', InputArgument::OPTIONAL, 'YML file path for configuration')
            ->addOption('skip-overrides', null, InputOption::VALUE_NONE, 'Skip installing/uninstalling module overrides')
            ->addOption('json', null, InputOption::VALUE_NONE, 'For the "status" action, output the status as a JSON object instead of a table.')
            ->addOption(
                'from-zip',
                null,
                InputOption::VALUE_REQUIRED,
                sprintf('Zip archive (local path or http(s) URL) to install or upgrade the module from, no other module source is used (Allowed actions: %s).', implode(' / ', self::ZIP_ACTIONS))
            );
    }

    protected function init(InputInterface $input, OutputInterface $output)
    {
        $this->input = $input;
        $this->output = $output;
        // We need to have an employee or the module hooks don't work, see LegacyHookSubscriber
        // which only checks that an employee object is present. An anonymous employee (without id)
        // is enough.
        if (!$this->context->getContext()->employee) {
            $this->context->getContext()->employee = new Employee();
        }

        // We must initialize the language context because ModuleRepository depends on it for its cache key
        $this->contextBuilderPreparer->prepareLanguageId($this->configuration->get('PS_LANG_DEFAULT'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->init($input, $output);

        $skipOverrides = (bool) $input->getOption('skip-overrides');

        $moduleName = $input->getArgument('module name');
        $action = $input->getArgument('action');
        $file = $input->getArgument('file path');
        $zipSource = $input->getOption('from-zip');

        if (!in_array($action, $this->allowedActions)) {
            $this->displayMessage(
                $this->translator->trans(
                    'Unknown module action. It must be one of these values: %actions%',
                    ['%actions%' => implode(' / ', $this->allowedActions)],
                    'Admin.Modules.Notification'
                ),
                'error'
            );

            return 1;
        }

        if ($zipSource !== null && !in_array($action, self::ZIP_ACTIONS, true)) {
            $this->displayMessage(
                $this->translator->trans(
                    'The --from-zip option can only be used with these actions: %actions%',
                    ['%actions%' => implode(' / ', self::ZIP_ACTIONS)],
                    'Admin.Modules.Notification'
                ),
                'error'
            );

            return 1;
        }

        $isRemoteZip = $zipSource !== null && preg_match('#^https?://#i', $zipSource) === 1;
        try {
            $zipPath = $zipSource === null ? null : $this->prepareZip($zipSource, $moduleName, $isRemoteZip);
        } catch (ModuleErrorException $e) {
            $this->displayMessage($e->getMessage(), 'error');

            return 1;
        }

        if ($skipOverrides) {
            $disableModuleOriginaleValue = $this->configuration->get('PS_DISABLE_MODULE_OVERRIDES');
            $this->configuration->setTemporary('PS_DISABLE_MODULE_OVERRIDES', 1);
        }

        try {
            if ($action === 'configure') {
                $this->executeConfigureModuleAction($moduleName, $file);
            } elseif ($action === 'status') {
                return $this->executeStatusModuleAction($moduleName, (bool) $input->getOption('json'));
            } elseif ($zipPath !== null) {
                return $this->executeGenericModuleAction($action, $moduleName, $zipPath) ? 0 : 1;
            } else {
                $this->executeGenericModuleAction($action, $moduleName);
            }
        } finally {
            if ($skipOverrides) {
                $this->configuration->setTemporary('PS_DISABLE_MODULE_OVERRIDES', $disableModuleOriginaleValue);
            }
            if ($isRemoteZip && $zipPath !== null) {
                (new Filesystem())->remove($zipPath);
            }
        }

        return 0;
    }

    /**
     * Returns the local path of a zip archive containing the module, the only source the action may use.
     *
     * @throws ModuleErrorException
     */
    private function prepareZip(string $zipSource, string $moduleName, bool $isRemote): string
    {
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
        } catch (ModuleErrorException $e) {
            if ($isRemote) {
                (new Filesystem())->remove($zipPath);
            }

            throw $e;
        }

        foreach (self::MODULE_SOURCE_HOOKS as $hookName) {
            foreach ($this->hookManager->getHookedModuleIds($hookName) as $moduleId) {
                $this->hookManager->disableHooksForModule($moduleId);
            }
        }

        // An archive given on the command line is a deliberate choice, and the only source left (see above)
        if ($this->frozenModuleRegistry->isFrozen($moduleName)) {
            $this->frozenModuleRegistry->allowReplacementInCurrentProcess($moduleName);
            $this->displayMessage(
                $this->translator->trans(
                    'The module %module% is frozen: its files are replaced by the given archive, and it stays listed in %file%.',
                    ['%module%' => $moduleName, '%file%' => FrozenModuleRegistry::FILE_PATH],
                    'Admin.Modules.Notification'
                ),
                'comment'
            );
        }

        return $zipPath;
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
        } catch (HttpClientExceptionInterface $e) {
            $filesystem->remove($zipPath);

            throw new ModuleErrorException($this->translator->trans(
                'Cannot download the zip archive %url%. %error%',
                ['%url%' => $url, '%error%' => $e->getMessage()],
                'Admin.Modules.Notification'
            ), 0, $e);
        }

        return $zipPath;
    }

    protected function executeConfigureModuleAction($moduleName, $file = null)
    {
        $this->moduleSelfConfigurator->module($moduleName);
        if ($file) {
            $this->moduleSelfConfigurator->file($file);
        }

        // Check if validation passed and exit in case of errors
        $errors = $this->moduleSelfConfigurator->validate();
        if (!empty($errors)) {
            // Display errors as a list
            $errors = array_map(function ($val) { return '- ' . $val; }, $errors);
            // And add a default message at the top
            array_unshift($errors, $this->translator->trans(
                'Validation of configuration details failed:',
                [],
                'Admin.Modules.Notification'
            ));
            $this->displayMessage($errors, 'error');

            return;
        }

        // Actual configuration
        $this->moduleSelfConfigurator->configure();
        $this->displayMessage(
            $this->translator->trans('Configuration successfully applied.', [], 'Admin.Modules.Notification'),
            'info'
        );
    }

    /**
     * Read-only action: reports whether the module is installed and enabled, along with its versions.
     */
    protected function executeStatusModuleAction(string $moduleName, bool $asJson): int
    {
        try {
            /** @var ModuleInfos $moduleInfos */
            $moduleInfos = $this->queryBus->handle(new GetModuleInfos($moduleName));
        } catch (ModuleNotFoundException) {
            $this->displayMessage(
                $this->translator->trans(
                    'Module %module% was not found on disk.',
                    ['%module%' => $moduleName],
                    'Admin.Modules.Notification'
                ),
                'error'
            );

            return 1;
        }

        if ($asJson) {
            $this->output->writeln((string) json_encode([
                'technical_name' => $moduleInfos->getTechnicalName(),
                'module_id' => $moduleInfos->getModuleId(),
                'installed' => $moduleInfos->isInstalled(),
                'enabled' => $moduleInfos->isEnabled(),
                'version' => $moduleInfos->getModuleVersion(),
                'installed_version' => $moduleInfos->getInstalledVersion(),
            ]));

            return 0;
        }

        $table = new Table($this->output);
        $table->setRows([
            ['Technical name', $moduleInfos->getTechnicalName()],
            ['Module ID', null === $moduleInfos->getModuleId() ? '-' : (string) $moduleInfos->getModuleId()],
            ['Installed', $moduleInfos->isInstalled() ? 'yes' : 'no'],
            ['Enabled', $moduleInfos->isEnabled() ? 'yes' : 'no'],
            ['Version (disk)', $moduleInfos->getModuleVersion()],
            ['Version (installed)', $moduleInfos->getInstalledVersion() ?? '-'],
        ]);
        $table->render();

        return 0;
    }

    protected function executeGenericModuleAction($action, $moduleName, ?string $source = null): bool
    {
        $succeeded = $source === null
            ? $this->moduleManager->{$action}($moduleName)
            : $this->moduleManager->{$action}($moduleName, $source);

        if ($succeeded) {
            $this->displayMessage(
                $this->translator->trans(
                    '%action% action on module %module% succeeded.',
                    [
                        '%action%' => ucfirst(AdminModuleDataProvider::ACTIONS_TRANSLATION_LABELS[$action]),
                        '%module%' => $moduleName, ],
                    'Admin.Modules.Notification'
                )
            );

            return true;
        }

        $error = $this->moduleManager->getError($moduleName);
        $this->displayMessage(
            $this->translator->trans(
                'Cannot %action% module %module%. %error_details%',
                [
                    '%action%' => str_replace('_', ' ', $action),
                    '%module%' => $moduleName,
                    '%error_details%' => $error, ],
                'Admin.Modules.Notification'
            ),
            'error'
        );

        return false;
    }

    protected function displayMessage($message, $type = 'info')
    {
        /** @var FormatterHelper $formatter */
        $formatter = $this->getHelper('formatter');

        $this->output->writeln(
            $formatter->formatBlock($message, $type, true)
        );
    }
}

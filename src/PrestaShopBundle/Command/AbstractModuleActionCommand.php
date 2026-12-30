<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Command;

use LogicException;
use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\LegacyContextLoader;
use PrestaShop\PrestaShop\Adapter\Module\AdminModuleDataProvider;
use PrestaShop\PrestaShop\Adapter\Shop\Context as ShopContext;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Module\ModuleManager;
use PrestaShopBundle\Service\Command\ModuleActionProcess;
use PrestaShopBundle\Service\Command\ModuleZipSource;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

abstract class AbstractModuleActionCommand extends AbstractModuleCommand
{
    public function __construct(
        TranslatorInterface $translator,
        LegacyContext $context,
        ContextBuilderPreparer $contextBuilderPreparer,
        Configuration $configuration,
        ShopContext $shopContext,
        #[Autowire(service: 'prestashop.adapter.legacy_context_loader')]
        LegacyContextLoader $legacyContextLoader,
        protected readonly ModuleManager $moduleManager,
        private readonly ?ModuleZipSource $moduleZipSource = null,
        private readonly ?ModuleActionProcess $moduleActionProcess = null,
    ) {
        parent::__construct($translator, $context, $contextBuilderPreparer, $configuration, $shopContext, $legacyContextLoader);
    }

    abstract protected function getAction(): string;

    protected function configure(): void
    {
        $action = $this->getAction();

        $this
            ->setName(sprintf('prestashop:module:%s', $action))
            ->setDescription(sprintf('%s one or more modules', ucfirst($action)))
            ->addArgument(
                'modules',
                InputArgument::REQUIRED | InputArgument::IS_ARRAY,
                'Modules on which the action will be executed'
            )
            ->addOption(
                'skip-overrides',
                null,
                InputOption::VALUE_NONE,
                'Skip installing/uninstalling module overrides'
            );

        if (in_array($action, ['install', 'upgrade'], true)) {
            $this->addOption('from-zip', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Use a local ZIP archive or an HTTP(S) URL. For multiple modules, repeat --from-zip=module:archive for each module with a ZIP source.');
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->initializeContext($input, $output)) {
            return Command::INVALID;
        }

        $skipOverrides = (bool) $input->getOption('skip-overrides');
        $moduleNames = $input->getArgument('modules');
        $action = $this->getAction();
        $zipOptions = $input->hasOption('from-zip') ? (array) $input->getOption('from-zip') : [];
        $zipSources = $this->parseZipSources($moduleNames, $zipOptions);
        if ($zipSources === null) {
            return Command::INVALID;
        }

        if (count($moduleNames) > 1 && $this->requiresIsolation($action, $moduleNames, $zipSources !== [])) {
            if ($this->moduleActionProcess === null) {
                throw new LogicException('A process runner is required for isolated module actions.');
            }

            return $this->moduleActionProcess->run((string) $this->getName(), $moduleNames, $zipSources, $input, $output);
        }

        $hasErrors = false;

        if ($skipOverrides) {
            $disableModuleOriginalValue = $this->configuration->get('PS_DISABLE_MODULE_OVERRIDES', null, $this->shopContext->getShopConstraint());
            $this->configuration->setTemporary('PS_DISABLE_MODULE_OVERRIDES', 1);
        }

        try {
            foreach ($moduleNames as $moduleName) {
                $zipSource = $zipSources[$moduleName] ?? null;
                $zipPath = null;
                try {
                    if ($zipSource !== null) {
                        if ($this->moduleZipSource === null) {
                            throw new LogicException('A ZIP source service is required for --from-zip.');
                        }
                        $zipPath = $this->moduleZipSource->prepare($zipSource, $moduleName);
                    }
                    // A failing module must not prevent the remaining modules
                    // in a bulk action from being processed.
                    if (!$this->executeModuleAction($action, $moduleName, $zipPath)) {
                        $hasErrors = true;
                    }
                } catch (Throwable $e) {
                    $hasErrors = true;

                    $this->displayMessage(
                        $this->translator->trans(
                            'Cannot %action% module %module%. %error_details%',
                            [
                                '%action%' => str_replace('_', ' ', $action),
                                '%module%' => $moduleName,
                                '%error_details%' => $e->getMessage(),
                            ],
                            'Admin.Modules.Notification'
                        ),
                        'error'
                    );
                } finally {
                    ModuleZipSource::cleanup($zipSource, $zipPath);
                }
            }
        } finally {
            if ($skipOverrides) {
                $this->configuration->setTemporary('PS_DISABLE_MODULE_OVERRIDES', $disableModuleOriginalValue);
            }
        }

        return $hasErrors ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param list<string> $moduleNames
     */
    private function requiresIsolation(string $action, array $moduleNames, bool $hasZipSources): bool
    {
        // Upgrade scripts declare global functions. ZIP sources also disable competing hooks for the current process.
        if ($action === 'upgrade' || $hasZipSources) {
            return true;
        }

        if ($action === 'install') {
            // Installing an already installed module delegates to its upgrade.
            foreach ($moduleNames as $moduleName) {
                if ($this->moduleManager->isInstalled($moduleName)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<string> $modules
     * @param list<string> $options
     *
     * @return array<string, string>|null
     */
    private function parseZipSources(array $modules, array $options): ?array
    {
        if (count($modules) === 1 && count($options) === 1 && $options[0] !== '' && !str_starts_with($options[0], $modules[0] . ':')) {
            return [$modules[0] => $options[0]];
        }

        $sources = [];
        foreach ($options as $option) {
            [$module, $source] = array_pad(explode(':', $option, 2), 2, '');
            if (!in_array($module, $modules, true) || $source === '') {
                $this->displayMessage($this->translator->trans('Invalid --from-zip value. Use --from-zip=module:archive for a requested module.', [], 'Admin.Modules.Notification'), 'error');

                return null;
            }
            if (isset($sources[$module])) {
                $this->displayMessage($this->translator->trans('A ZIP archive has already been provided for module "%module%".', ['%module%' => $module], 'Admin.Modules.Notification'), 'error');

                return null;
            }
            $sources[$module] = $source;
        }

        return $sources;
    }

    private function executeModuleAction(string $action, string $moduleName, ?string $zipPath): bool
    {
        $succeeded = $zipPath === null
            ? $this->moduleManager->{$action}($moduleName)
            : $this->moduleManager->{$action}($moduleName, $zipPath);

        if ($succeeded) {
            $this->displayMessage(
                $this->translator->trans(
                    '%action% action on module %module% succeeded.',
                    [
                        '%action%' => ucfirst(AdminModuleDataProvider::ACTIONS_TRANSLATION_LABELS[$action]),
                        '%module%' => $moduleName,
                    ],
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
                    '%error_details%' => $error,
                ],
                'Admin.Modules.Notification'
            ),
            'error'
        );

        return false;
    }
}

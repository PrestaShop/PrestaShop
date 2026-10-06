<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Command;

use PrestaShop\PrestaShop\Adapter\Configuration;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Adapter\LegacyContextLoader;
use PrestaShop\PrestaShop\Adapter\Shop\Context as ShopContext;
use PrestaShop\PrestaShop\Core\CommandBus\CommandBusInterface;
use PrestaShop\PrestaShop\Core\Context\ContextBuilderPreparer;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Module\Query\GetModuleInfos;
use PrestaShop\PrestaShop\Core\Domain\Module\QueryResult\ModuleInfos;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

final class ModuleStatusCommand extends AbstractModuleCommand
{
    public function __construct(
        TranslatorInterface $translator,
        LegacyContext $context,
        ContextBuilderPreparer $contextBuilderPreparer,
        Configuration $configuration,
        ShopContext $shopContext,
        #[Autowire(service: 'prestashop.adapter.legacy_context_loader')]
        LegacyContextLoader $legacyContextLoader,
        private readonly CommandBusInterface $queryBus,
    ) {
        parent::__construct($translator, $context, $contextBuilderPreparer, $configuration, $shopContext, $legacyContextLoader);
    }

    protected function configure(): void
    {
        $this
            ->setName('prestashop:module:status')
            ->setDescription('Show the status of one or more modules')
            ->addArgument('modules', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Modules whose status will be displayed')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output a JSON object for one module or an array for multiple modules.')
            ->setHelp('Defaults to all shops. In all-shops or shop-group context, enabled means enabled in at least one active shop of that context, not necessarily all shops. Use --id_shop or --id_shop_group to select a context. In bulk mode, failed modules are omitted from the JSON array, diagnostics go to stderr, and any failure returns exit code 1.');
    }

    protected function supportsExplicitShopContext(): bool
    {
        return true;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $moduleNames = $input->getArgument('modules');
        $bulk = count($moduleNames) > 1;
        $diagnostics = $output;
        if ($bulk) {
            $diagnostics = $output instanceof ConsoleOutputInterface
                ? $output->getErrorOutput()
                : (new ConsoleOutput($output->getVerbosity(), $output->isDecorated()))->getErrorOutput();
        }

        if (!$this->initializeContext($input, $diagnostics)) {
            return Command::INVALID;
        }

        $asJson = (bool) $input->getOption('json');
        $results = [];
        $hasErrors = false;
        foreach ($moduleNames as $moduleName) {
            try {
                /** @var ModuleInfos $moduleInfos */
                $moduleInfos = $this->queryBus->handle(new GetModuleInfos($moduleName));
            } catch (Throwable $e) {
                if (!$bulk && !$e instanceof ModuleNotFoundException) {
                    throw $e;
                }

                $hasErrors = true;
                $this->displayMessage(
                    $this->translator->trans(
                        $e instanceof ModuleNotFoundException
                            ? 'Module %module% was not found on disk.'
                            : 'Cannot retrieve status of module %module%. %error_details%',
                        ['%module%' => $moduleName, '%error_details%' => $e->getMessage()],
                        'Admin.Modules.Notification'
                    ),
                    'error'
                );

                continue;
            }

            if ($asJson) {
                $results[] = [
                    'technical_name' => $moduleInfos->getTechnicalName(),
                    'module_id' => $moduleInfos->getModuleId(),
                    'installed' => $moduleInfos->isInstalled(),
                    'enabled' => $moduleInfos->isEnabled(),
                    'version' => $moduleInfos->getModuleVersion(),
                    'installed_version' => $moduleInfos->getInstalledVersion(),
                ];
            } else {
                $table = new Table($output);
                $table->setRows([
                    ['Technical name', $moduleInfos->getTechnicalName()],
                    ['Module ID', null === $moduleInfos->getModuleId() ? '-' : (string) $moduleInfos->getModuleId()],
                    ['Installed', $moduleInfos->isInstalled() ? 'yes' : 'no'],
                    ['Enabled', $moduleInfos->isEnabled() ? 'yes' : 'no'],
                    ['Version (disk)', $moduleInfos->getModuleVersion()],
                    ['Version (installed)', $moduleInfos->getInstalledVersion() ?? '-'],
                ]);
                $table->render();
            }
        }

        if ($asJson && ($bulk || !$hasErrors)) {
            $output->writeln((string) json_encode($bulk ? $results : $results[0], $bulk ? JSON_THROW_ON_ERROR : 0));
        }

        return $hasErrors ? Command::FAILURE : Command::SUCCESS;
    }
}

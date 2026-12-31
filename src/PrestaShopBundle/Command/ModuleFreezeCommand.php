<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Command;

use PrestaShop\PrestaShop\Core\Module\Exception\FrozenModuleConfigurationException;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ModuleFreezeCommand extends Command
{
    public function __construct(
        private readonly FrozenModuleRegistry $frozenModuleRegistry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('prestashop:module:freeze')
            ->setDescription('Freeze modules: their files are never replaced (upgrade, archive upload) until they are unfrozen')
            ->setHelp(sprintf('Writes the list of frozen modules to %s, a file meant to be versioned and deployed with the project.', FrozenModuleRegistry::FILE_PATH))
            ->addArgument('modules', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'Technical names of the modules');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string[] $moduleNames */
        $moduleNames = $input->getArgument('modules');

        try {
            $this->frozenModuleRegistry->freeze($moduleNames);
        } catch (FrozenModuleConfigurationException $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return self::FAILURE;
        }

        $output->writeln(sprintf('<info>Frozen: %s</info>', implode(', ', $moduleNames)));
        $frozenModules = $this->frozenModuleRegistry->getFrozenModules();
        $output->writeln(sprintf(
            'Frozen modules in %s: %s',
            FrozenModuleRegistry::FILE_PATH,
            $frozenModules === [] ? 'none' : implode(', ', $frozenModules)
        ));

        return self::SUCCESS;
    }
}

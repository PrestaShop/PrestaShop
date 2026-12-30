<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Service\Command;

use AppKernel;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\SymfonyCacheClearer;
use PrestaShop\PrestaShop\Core\Cache\Clearer\BatchCacheClearSchedulerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ModuleActionProcess
{
    public function __construct(
        private readonly string $consolePath,
        private readonly BatchCacheClearSchedulerInterface $cacheClearer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Run the command in a separate PHP process for each module, in the given order.
     * Continue after a module fails and return failure if any module failed.
     * The parent schedules a single Symfony cache clear for the batch.
     *
     * @param list<string> $modules
     * @param array<string, string> $moduleFiles ZIP sources or configuration files keyed by module name
     */
    public function run(string $command, array $modules, array $moduleFiles, InputInterface $input, OutputInterface $output, string $fileOption = 'from-zip'): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorStyle = new SymfonyStyle($input, $errorOutput);
        if (!function_exists('proc_open')) {
            $errorStyle->error($this->translator->trans('Running isolated module actions requires the PHP function proc_open.', [], 'Admin.Modules.Notification'));

            return Command::FAILURE;
        }

        $arguments = $this->getProcessArguments($command, $input, $output);
        $status = Command::SUCCESS;
        // Take the locks before any child changes module files. The cache is rebuilt at parent shutdown.
        if (!$this->cacheClearer->scheduleForBatch()) {
            $errorStyle->error($this->translator->trans('Could not lock the Symfony cache for the batch. No module actions were started.', [], 'Admin.Modules.Notification'));

            return Command::FAILURE;
        }

        // A previous install or upgrade may have changed the services used by the next child.
        $isolateCache = in_array($command, ['prestashop:module:install', 'prestashop:module:upgrade'], true);
        $filesystem = new Filesystem();
        foreach ($modules as $module) {
            $moduleArguments = $arguments;
            if (isset($moduleFiles[$module])) {
                // Pass the module prefix so the child sees exactly the same mapping, even for paths containing colons.
                $moduleArguments[] = '--' . $fileOption . '=' . $module . ':' . $moduleFiles[$module];
            }

            $cacheDir = null;
            try {
                $environment = [SymfonyCacheClearer::DEFER_CLEAR_ENV => '1'];
                if ($isolateCache) {
                    $cacheDir = sys_get_temp_dir() . '/ps_module_action_' . bin2hex(random_bytes(16));
                    $filesystem->mkdir($cacheDir, 0700);
                    $environment[AppKernel::MODULE_ACTION_CACHE_DIR_ENV] = $cacheDir;
                }

                $process = new Process(
                    [...$moduleArguments, '--', $module],
                    env: $environment,
                    timeout: null,
                );
                $exitCode = $process->run(static function (string $type, string $buffer) use ($output, $errorOutput): void {
                    ($type === Process::ERR ? $errorOutput : $output)->write($buffer, false, OutputInterface::OUTPUT_RAW);
                });
                if ($exitCode !== 0) {
                    $status = Command::FAILURE;
                }
            } catch (ExceptionInterface|IOException $e) {
                $status = Command::FAILURE;
                $errorStyle->error($this->translator->trans('Cannot run %command% for module %module%. %error_details%', [
                    '%command%' => $command,
                    '%module%' => $module,
                    '%error_details%' => $e->getMessage(),
                ], 'Admin.Modules.Notification'));
            } finally {
                if ($cacheDir !== null) {
                    try {
                        $filesystem->remove($cacheDir);
                    } catch (IOException $e) {
                        $status = Command::FAILURE;
                        $errorStyle->error($e->getMessage());
                    }
                }
            }
        }

        return $status;
    }

    /**
     * @return list<string>
     */
    private function getProcessArguments(string $command, InputInterface $input, OutputInterface $output): array
    {
        $arguments = [
            PHP_BINARY,
            $this->consolePath,
            $command,
            '--no-interaction',
            '--env=' . $input->getParameterOption(['--env', '-e'], getenv('SYMFONY_ENV') ?: 'dev', true),
            '--app-id=' . $input->getParameterOption('--app-id', getenv('APP_ID') ?: 'admin', true),
        ];
        foreach (['id_shop', 'id_shop_group'] as $option) {
            if ($input->hasOption($option) && $input->getOption($option) !== null) {
                $arguments[] = '--' . $option . '=' . $input->getOption($option);
            }
        }
        foreach (['no-debug', 'skip-overrides'] as $option) {
            if ($input->hasOption($option) && $input->getOption($option)) {
                $arguments[] = '--' . $option;
            }
        }
        $arguments[] = $output->isDecorated() ? '--ansi' : '--no-ansi';
        $verbosity = match ($output->getVerbosity()) {
            OutputInterface::VERBOSITY_QUIET => '--quiet',
            OutputInterface::VERBOSITY_VERBOSE => '-v',
            OutputInterface::VERBOSITY_VERY_VERBOSE => '-vv',
            OutputInterface::VERBOSITY_DEBUG => '-vvv',
            default => null,
        };
        if ($verbosity !== null) {
            $arguments[] = $verbosity;
        }

        return $arguments;
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Command;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileTypeNotAllowedException;
use PrestaShop\PrestaShop\Core\Storage\StorageInterface;
use PrestaShop\PrestaShop\Core\Storage\StorageRegistryInterface;
use PrestaShopBundle\Storage\AbstractFlysystemStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Copies the files of a storage to another filesystem (ADR 0026): the backend it is about to use, or
 * the local disk to roll back. The source is never deleted.
 */
#[AsCommand(
    name: 'prestashop:storage:copy',
    description: 'Copy the files of a storage to another Flysystem filesystem, before app/config/storage.yml points to it',
)]
final class StorageCopyCommand extends Command
{
    public function __construct(
        private readonly StorageRegistryInterface $storageRegistry,
        private readonly ContainerInterface $container,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('storage', InputArgument::REQUIRED, 'Name of the storage, such as "images"')
            ->addArgument('target', InputArgument::REQUIRED, 'Id of the public Flysystem filesystem service to copy to, defined in app/config/storage.yml')
            ->addOption('only-missing', null, InputOption::VALUE_NONE, 'Copy only the files missing on the target, or whose size or last modification changed since a first copy')
            ->setHelp(<<<'HELP'
                A live shop keeps writing during the copy, so a storage is moved in two passes, both before
                the switch, while the storage still reads from its current backend:
                  1. a first copy, with the shop open;
                  2. maintenance mode, then a second pass with --only-missing;
                  3. app/config/storage.yml switched, cache cleared on every node;
                  4. maintenance mode off.
                To roll back, the files written on the new backend since the switch are copied back the same
                way, to a public local filesystem service, before app/config/storage.yml is reverted.
                Files deleted from the source after the first pass stay on the target.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $storageName = (string) $input->getArgument('storage');
        $targetId = (string) $input->getArgument('target');
        $onlyMissing = (bool) $input->getOption('only-missing');

        if (!$this->storageRegistry->has($storageName)) {
            $io->error(sprintf('Storage "%s" does not exist, the storages are: %s.', $storageName, implode(', ', $this->storageRegistry->getNames())));

            return self::FAILURE;
        }
        $source = $this->storageRegistry->get($storageName);
        if (!$source instanceof AbstractFlysystemStorage) {
            $io->error(sprintf('Storage "%s" is not a Flysystem storage of the core, it cannot be copied.', $storageName));

            return self::FAILURE;
        }
        if (!$this->container->has($targetId) || !($filesystem = $this->container->get($targetId)) instanceof FilesystemOperator) {
            $io->error(sprintf('"%s" is not a public Flysystem filesystem service. Define it in app/config/storage.yml with "public: true".', $targetId));

            return self::FAILURE;
        }
        try {
            if ($this->sharesLocation($source, $filesystem)) {
                $io->error(sprintf('Storage "%s" already stores its files where "%s" does: run the copy before switching app/config/storage.yml, and roll back to another location.', $storageName, $targetId));

                return self::FAILURE;
            }
        } catch (FilesystemException|StorageException $e) {
            $io->error(sprintf('"%s" could not be written: %s', $targetId, $e->getMessage()));

            return self::FAILURE;
        }
        // The target follows the rules of the storage: content type, accepted file types
        $target = $source->withFilesystem($filesystem);

        $copied = $unchanged = 0;
        $skipped = $failed = [];
        try {
            foreach ($source->listFiles('', true) as $path) {
                try {
                    if ($onlyMissing && $this->isUpToDate($source, $target, $path)) {
                        ++$unchanged;
                        continue;
                    }

                    $stream = $source->readStream($path);
                    try {
                        $target->writeStream($path, $stream);
                    } finally {
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }
                    ++$copied;
                    $io->writeln($path, OutputInterface::VERBOSITY_VERBOSE);
                } catch (StorageFileTypeNotAllowedException) {
                    $skipped[] = $path;
                } catch (StorageException $e) {
                    $failed[] = sprintf('%s: %s', $path, $e->getMessage());
                }
            }
        } catch (StorageException $e) {
            // A listing failure, such as a symbolic link the local disk refuses to list
            $io->error(sprintf('The files of storage "%s" could not be listed: %s', $storageName, $e->getMessage()));

            return self::FAILURE;
        }

        if ($skipped) {
            $io->note(array_merge(['Not of a static type the storage accepts, so not served from it, hence not copied:'], $skipped));
        }
        if ($failed) {
            $io->error(array_merge([sprintf('%d file(s) could not be copied, run the command again with --only-missing:', count($failed))], $failed));

            return self::FAILURE;
        }
        $io->success(sprintf('%d file(s) copied, %d already up to date, %d skipped.', $copied, $unchanged, count($skipped)));

        return self::SUCCESS;
    }

    /**
     * A file copied onto itself would be emptied. Another service may point to the same location, such as
     * a local filesystem on the directory of the storage, hence a probe file rather than an identity check.
     */
    private function sharesLocation(StorageInterface $source, FilesystemOperator $target): bool
    {
        $probe = sprintf('.storage-copy-probe-%s', bin2hex(random_bytes(8)));
        $target->write($probe, '');
        try {
            return $source->fileExists($probe);
        } finally {
            $target->delete($probe);
        }
    }

    private function isUpToDate(StorageInterface $source, StorageInterface $target, string $path): bool
    {
        return $target->fileExists($path)
            && $target->fileSize($path) === $source->fileSize($path)
            && $target->lastModified($path) >= $source->lastModified($path);
    }
}

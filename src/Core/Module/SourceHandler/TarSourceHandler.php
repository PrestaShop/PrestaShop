<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Module\SourceHandler;

use Phar;
use PharData;
use PrestaShop\PrestaShop\Core\Foundation\Filesystem\FileSystem as PsFileSystem;
use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class TarSourceHandler implements SourceHandlerInterface
{
    private const AUTHORIZED_MIME = [
        'application/gzip',
        'application/x-gzip',
        'application/x-gtar',
        'application/x-tgz',
        'application/x-tar',
    ];

    // Same module name rule as ZipSourceHandler: a single folder name, no nested path
    private const MODULE_REGEX = '/^([a-zA-Z0-9_-]+)\/\1\.php$/i'; // module_name/module_name.php

    private const EXTRACTION_FOLDER_ATTEMPTS = 5;

    /** @var string */
    protected $modulePath;

    /** @var TranslatorInterface */
    protected $translator;

    /** @var string Folder where archives are extracted and checked before being copied to the modules directory */
    private $sandboxPath;

    /** @var Filesystem */
    private $filesystem;

    public function __construct(string $modulePath, TranslatorInterface $translator, ?string $sandboxPath = null)
    {
        $this->modulePath = rtrim($modulePath, '/') . '/';
        $this->translator = $translator;
        // Same sandbox as SafeZipExtractor; the system temp dir only outside a shop
        $sandboxPath = $sandboxPath ?? (defined('_PS_CACHE_DIR_') ? _PS_CACHE_DIR_ . 'sandbox' : sys_get_temp_dir());
        $this->sandboxPath = rtrim($sandboxPath, '/\\') . DIRECTORY_SEPARATOR;
        $this->filesystem = new Filesystem();
    }

    public function canHandle($source): bool
    {
        return is_file($source) && in_array(mime_content_type($source), self::AUTHORIZED_MIME, true);
    }

    public function getModuleName($source): string
    {
        $archivePath = $this->copyToNamedArchive($source);

        try {
            $archive = new PharData($archivePath);
            $iterator = new RecursiveIteratorIterator($archive);
            foreach ($iterator as $file) {
                if (preg_match(self::MODULE_REGEX, $iterator->getSubPathName(), $matches)) {
                    return $matches[1];
                }
            }
        } catch (Throwable $e) {
            // Not a readable archive; fall through to the exception below.
        } finally {
            $this->removeNamedArchive($archivePath);
        }

        throw new ModuleErrorException(
            $this->translator->trans(
                'This file does not seem to be a valid module archive',
                [],
                'Admin.Modules.Notification'
            )
        );
    }

    public function handle(string $source): void
    {
        // Resolve (and validate) the module name before extracting anything, like ZipSourceHandler
        $moduleName = $this->getModuleName($source);
        $archivePath = $this->copyToNamedArchive($source);
        $extractionFolder = null;

        try {
            // Extract into a private sandbox folder first: PharData normalizes entries such as
            // "../file", "/abs/file" or "other_module/file" into the destination instead of
            // rejecting them, and its iterator does not even list them, so entry names alone
            // cannot confine the extraction. Only the module folder is then copied into the
            // modules directory, so nothing else from the archive reaches it and a failed
            // extraction leaves the modules directory untouched.
            $extractionFolder = $this->createExtractionFolder();
            $archive = new PharData($archivePath);
            $archive->extractTo($extractionFolder, null, true);

            $extractedModule = $extractionFolder . DIRECTORY_SEPARATOR . $moduleName;
            if (!is_dir($extractedModule) || is_link($extractedModule)) {
                throw new RuntimeException(sprintf('The archive has no "%s" folder.', $moduleName));
            }

            $this->filesystem->mirror(
                $extractedModule,
                $this->modulePath . $moduleName,
                null,
                ['override' => true]
            );
        } catch (Throwable $e) {
            throw new ModuleErrorException(
                $this->translator->trans(
                    'Cannot extract module in %path%. %error%',
                    [
                        '%path%' => $this->modulePath,
                        '%error%' => $e->getMessage(),
                    ],
                    'Admin.Modules.Notification'
                )
            );
        } finally {
            if (null !== $extractionFolder) {
                try {
                    $this->filesystem->remove($extractionFolder);
                } catch (Throwable $e) {
                    // Left in the sandbox, removed with the cache
                }
            }
            $this->removeNamedArchive($archivePath);
        }
    }

    /**
     * Creates an empty private folder with a random name in the sandbox.
     * An existing path (folder, file or link) is never reused, another name is tried.
     */
    private function createExtractionFolder(): string
    {
        $this->filesystem->mkdir($this->sandboxPath);
        for ($attempt = 0; $attempt < self::EXTRACTION_FOLDER_ATTEMPTS; ++$attempt) {
            $extractionFolder = $this->sandboxPath . 'extract_' . bin2hex(random_bytes(8));
            // exists() does not see a link whose target is missing, hence is_link()
            if ($this->filesystem->exists($extractionFolder) || is_link($extractionFolder)) {
                continue;
            }

            $this->filesystem->mkdir($extractionFolder, PsFileSystem::PRIVATE_MODE_FOLDER);

            return $extractionFolder;
        }

        throw new RuntimeException('No extraction folder can be created in the sandbox.');
    }

    /**
     * PharData detects the archive format from the file name extension, but uploaded files are
     * stored under an extension-less temporary name. Copy the source to a temporary file that
     * keeps the .tar.gz extension so PharData can open it.
     *
     * @throws ModuleErrorException
     */
    private function copyToNamedArchive(string $source): string
    {
        $archivePath = sprintf('%s/%s.tar.gz', sys_get_temp_dir(), uniqid('ps_module_', true));

        if (!is_file($source) || !copy($source, $archivePath)) {
            throw new ModuleErrorException(
                $this->translator->trans(
                    'Cannot read the uploaded module archive.',
                    [],
                    'Admin.Modules.Notification'
                )
            );
        }

        return $archivePath;
    }

    private function removeNamedArchive(string $archivePath): void
    {
        if (!is_file($archivePath)) {
            return;
        }

        try {
            // PharData keeps the archive open; this releases it and removes the temporary file.
            Phar::unlinkArchive($archivePath);
        } catch (Throwable $e) {
            @unlink($archivePath);
        }
    }
}

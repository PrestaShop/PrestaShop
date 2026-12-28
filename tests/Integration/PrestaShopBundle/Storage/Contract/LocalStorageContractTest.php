<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Storage\Contract;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageFileNotFoundException;
use PrestaShop\PrestaShop\Core\Storage\Exception\StorageOperationException;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;
use Tests\Unit\PrestaShopBundle\Storage\Contract\AbstractStorageContractTestCase;

/**
 * The local disk, configured as in storage.yml.
 */
class LocalStorageContractTest extends AbstractStorageContractTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/ps_storage_contract_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            chmod($this->root, 0o755);
            (new SymfonyFilesystem())->remove($this->root);
        }
    }

    protected function createFilesystem(): FilesystemOperator
    {
        return new Filesystem(new LocalFilesystemAdapter(
            $this->root,
            new PortableVisibilityConverter(0o644, 0o644, 0o755, 0o755, 'public'),
            LOCK_EX,
            LocalFilesystemAdapter::DISALLOW_LINKS,
            null,
            true,
        ));
    }

    public function testPermissionsAreTheOnesOfTheNativeFunctionsAndNeverChanged(): void
    {
        $umask = umask(0o022);
        try {
            $this->createStorage()->write('directory/private.txt', 'content');
            $this->createPublicStorage()->write('directory/public.txt', 'content');
            chmod($this->root . '/directory/public.txt', 0o664);
            $this->createPublicStorage()->write('directory/public.txt', 'replaced');
        } finally {
            umask($umask);
        }

        $this->assertSame('0644', substr(sprintf('%o', fileperms($this->root . '/directory/private.txt')), -4));
        $this->assertSame('0664', substr(sprintf('%o', fileperms($this->root . '/directory/public.txt')), -4));
        $this->assertSame('0755', substr(sprintf('%o', fileperms($this->root . '/directory')), -4));
    }

    public function testListingASymbolicLinkFailsRatherThanLeavingItsFilesOut(): void
    {
        $storage = $this->createStorage();
        $storage->write('real/file.txt', 'content');
        symlink($this->root . '/real', $this->root . '/linked');

        $this->assertSame('content', $storage->read('linked/file.txt'));
        $this->expectException(StorageOperationException::class);
        iterator_to_array($storage->listFiles('', true), false);
    }

    public function testAnyOtherFailureThrowsAnOperationExceptionAndNotNotFound(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('Permissions are not enforced for root.');
        }
        $storage = $this->createStorage();
        $storage->write('unreadable.txt', 'content');
        chmod($this->root . '/unreadable.txt', 0o000);

        try {
            $storage->read('unreadable.txt');
            $this->fail('Reading an unreadable file should fail.');
        } catch (StorageOperationException $e) {
            $this->assertNotInstanceOf(StorageFileNotFoundException::class, $e);
        }

        chmod($this->root, 0o555);
        $this->expectException(StorageOperationException::class);
        $storage->write('new.txt', 'content');
    }
}

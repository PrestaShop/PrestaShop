<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Storage\Contract;

use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;

/**
 * The in-memory adapter is the one unit tests of file-handling code use, so it must not differ from the others.
 */
class MemoryStorageContractTest extends AbstractStorageContractTestCase
{
    protected function createFilesystem(): FilesystemOperator
    {
        return new Filesystem(new InMemoryFilesystemAdapter());
    }
}

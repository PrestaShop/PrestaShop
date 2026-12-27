<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Adapter\Cache\Clearer;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Cache\Clearer\ClassIndexCacheClearer;
use Symfony\Component\Filesystem\Filesystem;

class ClassIndexCacheClearerTest extends TestCase
{
    private string $otherEnvironmentDir;

    protected function setUp(): void
    {
        $this->otherEnvironmentDir = dirname(_PS_CACHE_DIR_) . '/' . uniqid('other_env_');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->otherEnvironmentDir);
    }

    public function testClearRemovesTheClassIndexOfEveryEnvironment(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile(_PS_CACHE_DIR_ . 'class_index.php', '<?php return [];');
        $filesystem->dumpFile($this->otherEnvironmentDir . '/class_index.php', '<?php return [];');

        (new ClassIndexCacheClearer())->clear();

        $this->assertFileDoesNotExist(_PS_CACHE_DIR_ . 'class_index.php');
        $this->assertFileDoesNotExist($this->otherEnvironmentDir . '/class_index.php');
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpProcess;

/**
 * The class index is built once per process, so each case runs in its own PHP process,
 * on a temporary shop which uses the real core classes and has its own override directory.
 */
class DisableOverridesTest extends TestCase
{
    private const SHOP_OVERRIDE = <<<'PHP'
<?php
class Link extends LinkCore
{
    public function shopMethod()
    {
        return 'shop';
    }
}
PHP;

    private const MODULE_OVERRIDE = <<<'PHP'
<?php
class Link extends LinkCore
{
    public function moduleMethod()
    {
        return 'module';
    }
}
PHP;

    private string $shopDir;

    private string $overrideFile;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->shopDir = realpath(sys_get_temp_dir()) . '/' . uniqid('ps_overrides_');
        $this->overrideFile = $this->shopDir . '/override/classes/Link.php';

        foreach (['classes', 'controllers', 'config', 'vendor', 'src', 'app'] as $directory) {
            $this->filesystem->symlink(dirname(__DIR__, 3) . '/' . $directory, $this->shopDir . '/' . $directory);
        }
        $this->filesystem->dumpFile($this->overrideFile, self::SHOP_OVERRIDE);
        $this->filesystem->dumpFile($this->shopDir . '/modules/probe/override/classes/Link.php', self::MODULE_OVERRIDE);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->shopDir);
    }

    public function testOverridesAreLoadedByDefault(): void
    {
        $this->assertSame('loaded', $this->runInShop(false, "echo method_exists('Link', 'shopMethod') ? 'loaded' : 'ignored';"));
    }

    public function testOverridesAreIgnoredWhenDisabled(): void
    {
        $this->assertSame('ignored', $this->runInShop(true, "echo method_exists('Link', 'shopMethod') ? 'loaded' : 'ignored';"));
    }

    public function testInstallingAModuleKeepsTheExistingOverrideWhenOverridesAreDisabled(): void
    {
        $this->runInShop(true, $this->moduleCode('addOverride'));

        $content = file_get_contents($this->overrideFile);
        $this->assertStringContainsString('function shopMethod', $content);
        $this->assertStringContainsString('function moduleMethod', $content);
    }

    public function testUninstallingAModuleRemovesItsOverrideWhenOverridesAreDisabled(): void
    {
        $this->runInShop(false, $this->moduleCode('addOverride'));
        $this->assertStringContainsString('function moduleMethod', file_get_contents($this->overrideFile));

        $this->runInShop(true, $this->moduleCode('removeOverride'));

        $content = file_get_contents($this->overrideFile);
        $this->assertStringContainsString('function shopMethod', $content);
        $this->assertStringNotContainsString('function moduleMethod', $content);
    }

    private function moduleCode(string $method): string
    {
        return <<<PHP
class Probe extends Module
{
    public function __construct()
    {
        \$this->name = 'probe';
        \$this->version = '1.0.0';
        \$this->local_path = _PS_ROOT_DIR_ . '/modules/probe/';
    }
}
(new Probe())->$method('Link');
PHP;
    }

    private function runInShop(bool $disableOverrides, string $code): string
    {
        $this->filesystem->remove($this->shopDir . '/var');

        $process = new PhpProcess(sprintf(
            "<?php\ndefine('_PS_ROOT_DIR_', %s);\ndefine('_PS_DISABLE_OVERRIDES_', %s);\ndefine('_PS_MODE_DEV_', false);\n"
            . "require _PS_ROOT_DIR_ . '/config/defines.inc.php';\nrequire _PS_CONFIG_DIR_ . 'autoload.php';\n%s",
            var_export($this->shopDir, true),
            var_export($disableOverrides, true),
            $code
        ));
        $process->mustRun();

        return $process->getOutput();
    }
}

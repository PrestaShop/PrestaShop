<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Module\Exception\FrozenModuleConfigurationException;
use PrestaShop\PrestaShop\Core\Module\FrozenModuleRegistry;
use Symfony\Component\Filesystem\Filesystem;

class FrozenModuleRegistryTest extends TestCase
{
    private string $projectDir;

    private string $filePath;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('frozen_module_registry_test_', true);
        $this->filePath = $this->projectDir . '/' . FrozenModuleRegistry::FILE_PATH;
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testNoFileMeansNoFrozenModule(): void
    {
        $registry = new FrozenModuleRegistry($this->projectDir);

        $this->assertSame([], $registry->getFrozenModules());
        $this->assertFalse($registry->isFrozen('ps_checkout'));
        $this->assertFileDoesNotExist($this->filePath);
    }

    public function testReadsFrozenModules(): void
    {
        $this->writeFile('{"modules": ["vendormodule", "ps_checkout"]}');
        $registry = new FrozenModuleRegistry($this->projectDir);

        $this->assertTrue($registry->isFrozen('vendormodule'));
        $this->assertTrue($registry->isFrozen('ps_checkout'));
        $this->assertFalse($registry->isFrozen('ps_banner'));
    }

    public function testFreezeCreatesTheFileWithASortedUniqueList(): void
    {
        $registry = new FrozenModuleRegistry($this->projectDir);
        $registry->freeze(['vendormodule', 'ps_checkout', 'vendormodule']);

        $this->assertSame(['ps_checkout', 'vendormodule'], $registry->getFrozenModules());
        $this->assertSame(
            ['ps_checkout', 'vendormodule'],
            (new FrozenModuleRegistry($this->projectDir))->getFrozenModules()
        );
    }

    public function testFreezeAndUnfreezeKeepTheOtherKeysOfTheFile(): void
    {
        $this->writeFile('{"modules": ["ps_checkout"], "comment": "kept"}');
        $registry = new FrozenModuleRegistry($this->projectDir);

        $registry->freeze(['vendormodule']);
        $registry->unfreeze(['ps_checkout', 'not_frozen']);

        $this->assertSame(['vendormodule'], $registry->getFrozenModules());
        $this->assertSame(
            ['modules' => ['vendormodule'], 'comment' => 'kept'],
            json_decode((string) file_get_contents($this->filePath), true)
        );
    }

    public function testReplacementAllowedInCurrentProcessDoesNotChangeTheFile(): void
    {
        $this->writeFile('{"modules": ["ps_checkout", "vendormodule"]}');
        $registry = new FrozenModuleRegistry($this->projectDir);

        $registry->allowReplacementInCurrentProcess('ps_checkout');

        $this->assertFalse($registry->isFrozen('ps_checkout'));
        $this->assertTrue($registry->isFrozen('vendormodule'));
        $this->assertSame(['ps_checkout', 'vendormodule'], $registry->getFrozenModules());
        $this->assertTrue((new FrozenModuleRegistry($this->projectDir))->isFrozen('ps_checkout'));
    }

    public static function invalidFileProvider(): iterable
    {
        yield 'not JSON' => ['{"modules": ['];
        yield 'not an object' => ['"ps_checkout"'];
        yield 'modules is not a list' => ['{"modules": "ps_checkout"}'];
        yield 'invalid module name' => ['{"modules": ["../ps_checkout"]}'];
        yield 'module name is not a string' => ['{"modules": [{"name": "ps_checkout"}]}'];
    }

    #[DataProvider('invalidFileProvider')]
    public function testInvalidFileIsRefused(string $content): void
    {
        $this->writeFile($content);

        $this->expectException(FrozenModuleConfigurationException::class);
        (new FrozenModuleRegistry($this->projectDir))->isFrozen('ps_checkout');
    }

    public function testFreezeRefusesAnInvalidModuleName(): void
    {
        $registry = new FrozenModuleRegistry($this->projectDir);

        $this->expectException(FrozenModuleConfigurationException::class);
        $registry->freeze(['ps_checkout', 'modules/ps_checkout']);
    }

    private function writeFile(string $content): void
    {
        (new Filesystem())->dumpFile($this->filePath, $content);
    }
}

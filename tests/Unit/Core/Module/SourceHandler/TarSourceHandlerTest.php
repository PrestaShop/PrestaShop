<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Module\SourceHandler;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Module\Exception\ModuleErrorException;
use PrestaShop\PrestaShop\Core\Module\SourceHandler\TarSourceHandler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Resources\ResourceResetter;

class TarSourceHandlerTest extends TestCase
{
    private const UNHANDLABLE_SOURCE = 'unhandlablesource';
    private const VALID_SOURCE = __DIR__ . '/../../../../Resources/dummyFile/valid_module.tar.gz';

    /** @var TarSourceHandler */
    private $tarSourceHandler;

    /** @var string[] */
    private $archives = [];

    /**
     * @var ResourceResetter : responsible to reset resources used for tests
     */
    private $resourceResetter;

    public function setUp(): void
    {
        $this->resourceResetter = new ResourceResetter();
        $this->resourceResetter->backupTestModules();

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $this->tarSourceHandler = new TarSourceHandler(
            $this->resourceResetter::TEST_MODULES_DIR,
            $translator
        );
    }

    public function tearDown(): void
    {
        $this->resourceResetter->resetTestModules();
        foreach ($this->archives as $archive) {
            @unlink($archive);
        }
    }

    public function testCanHandle(): void
    {
        $this->assertFalse($this->tarSourceHandler->canHandle(self::UNHANDLABLE_SOURCE));
        $this->assertTrue($this->tarSourceHandler->canHandle(self::VALID_SOURCE));
    }

    public function testGetNameUnexistingSource(): void
    {
        $this->expectException(ModuleErrorException::class);
        $this->tarSourceHandler->getModuleName(self::UNHANDLABLE_SOURCE);
    }

    public function testGetNameValidSource(): void
    {
        $this->assertSame(
            'valid_module',
            $this->tarSourceHandler->getModuleName(self::VALID_SOURCE)
        );
    }

    /**
     * Uploaded files are stored under an extension-less temporary name; the handler must still
     * resolve the module name from such a file (this is the case that originally failed).
     */
    public function testGetNameValidSourceWithoutExtension(): void
    {
        $extensionLessCopy = tempnam(sys_get_temp_dir(), 'ps_module_upload_');
        copy(self::VALID_SOURCE, $extensionLessCopy);

        try {
            $this->assertSame(
                'valid_module',
                $this->tarSourceHandler->getModuleName($extensionLessCopy)
            );
        } finally {
            @unlink($extensionLessCopy);
        }
    }

    public function testHandleUnhandlableSource(): void
    {
        $this->expectException(ModuleErrorException::class);
        $this->tarSourceHandler->handle(self::UNHANDLABLE_SOURCE);
    }

    public function testHandleValidSource(): void
    {
        $this->tarSourceHandler->handle(self::VALID_SOURCE);
        $this->assertFileExists($this->resourceResetter::TEST_MODULES_DIR . '/valid_module/valid_module.php');
    }

    public function testGetNameRejectsAnInvalidModuleName(): void
    {
        $this->expectException(ModuleErrorException::class);
        $this->tarSourceHandler->getModuleName($this->createArchive(['bad.name/bad.name.php' => '<?php']));
    }

    public function testGetNameRejectsANestedModuleName(): void
    {
        $this->expectException(ModuleErrorException::class);
        $this->tarSourceHandler->getModuleName($this->createArchive(['a/b/a/b.php' => '<?php']));
    }

    public function testHandleInstallsOnlyTheModuleFolder(): void
    {
        $victimModule = $this->resourceResetter::TEST_MODULES_DIR . 'victim_module';
        mkdir($victimModule, 0777, true);
        file_put_contents($victimModule . '/victim_module.php', '<?php // original');

        $this->tarSourceHandler->handle($this->createArchive([
            'archive_module/archive_module.php' => '<?php',
            'archive_module_extra.txt' => 'text',
            'victim_module/victim_module.php' => '<?php // overwritten',
            'victim_module/planted.php' => '<?php // planted',
        ]));

        $this->assertFileExists($this->resourceResetter::TEST_MODULES_DIR . 'archive_module/archive_module.php');
        $this->assertFalse(file_exists($this->resourceResetter::TEST_MODULES_DIR . 'archive_module_extra.txt'));
        $this->assertSame('<?php // original', file_get_contents($victimModule . '/victim_module.php'));
        $this->assertFalse(file_exists($victimModule . '/planted.php'));
    }

    public function testHandleDoesNotWriteAnEntryOutsideTheModule(): void
    {
        $outsideFile = 'archive_module_outside_' . uniqid() . '.txt';
        $this->tarSourceHandler->handle($this->createArchive([
            'archive_module/archive_module.php' => '<?php',
            '../' . $outsideFile => 'text',
            '/tmp/' . $outsideFile => 'text',
        ]));

        $this->assertFileExists($this->resourceResetter::TEST_MODULES_DIR . 'archive_module/archive_module.php');
        $this->assertFalse(file_exists($this->resourceResetter::TEST_MODULES_DIR . $outsideFile));
        $this->assertFalse(file_exists(dirname(rtrim($this->resourceResetter::TEST_MODULES_DIR, '/')) . DIRECTORY_SEPARATOR . $outsideFile));
        $this->assertFalse(file_exists('/tmp/' . $outsideFile));
    }

    public function testHandleLeavesNothingInTheSandbox(): void
    {
        $sandbox = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ps-tar-sandbox-' . uniqid();
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $handler = new TarSourceHandler($this->resourceResetter::TEST_MODULES_DIR, $translator, $sandbox);

        try {
            $handler->handle($this->createArchive(['archive_module/archive_module.php' => '<?php']));

            $this->assertFileExists($this->resourceResetter::TEST_MODULES_DIR . 'archive_module/archive_module.php');
            $this->assertSame([], array_values(array_diff(scandir($sandbox), ['.', '..'])));
        } finally {
            @rmdir($sandbox);
        }
    }

    /**
     * Writes a raw ustar archive so entry names are kept exactly as given,
     * including "../" and absolute names that PharData would normalize on creation.
     *
     * @param array<string, string> $entries
     */
    private function createArchive(array $entries): string
    {
        $tar = '';
        foreach ($entries as $name => $content) {
            $header = str_pad($name, 100, "\0");
            $header .= str_pad(sprintf('%07o', 0644), 8, "\0");
            $header .= str_pad(sprintf('%07o', 0), 8, "\0");
            $header .= str_pad(sprintf('%07o', 0), 8, "\0");
            $header .= str_pad(sprintf('%011o', strlen($content)), 12, "\0");
            $header .= str_pad(sprintf('%011o', 1700000000), 12, "\0");
            $header .= str_repeat(' ', 8);
            $header .= '0';
            $header .= str_pad('', 100, "\0");
            $header .= "ustar\0" . '00';
            $header = str_pad($header, 512, "\0");
            $checksum = 0;
            for ($i = 0; $i < 512; ++$i) {
                $checksum += ord($header[$i]);
            }
            $header = substr_replace($header, sprintf('%06o', $checksum) . "\0 ", 148, 8);
            $tar .= $header . $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
        }
        $tar .= str_repeat("\0", 1024);

        $archive = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ps-tar-source-' . uniqid() . '.tar.gz';
        file_put_contents($archive, gzencode($tar));
        $this->archives[] = $archive;

        return $archive;
    }
}

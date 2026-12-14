<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Adapter\Import;

use ImageManager;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\Import\ImageCopier;
use PrestaShop\PrestaShop\Adapter\Tools;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;

class ImageCopierTest extends TestCase
{
    private const CATEGORY_ID = 999999;

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ps_image_copier_' . uniqid() . '/';
        mkdir($this->dir);
        ImageManager::clearDecodedSource();
    }

    protected function tearDown(): void
    {
        ImageManager::clearDecodedSource();
        (new Filesystem())->remove($this->dir);
    }

    public function testValidSourceIsImported(): void
    {
        $this->assertTrue($this->import($this->createSource()));
        $this->assertFileExists($this->dir . self::CATEGORY_ID . '.jpg');
    }

    public function testUndecodableSourceIsNotImported(): void
    {
        $corrupted = $this->createSource();
        $content = file_get_contents($corrupted);
        // Keep the PNG header readable but break the compressed pixel data
        file_put_contents($corrupted, substr($content, 0, 45) . str_repeat("\xFF", 64) . substr($content, 109));

        $this->assertFalse(@$this->import($corrupted));
        $this->assertFileDoesNotExist($this->dir . self::CATEGORY_ID . '.jpg');
        $this->assertSame([], glob($this->dir . 'ps_import*'));
    }

    private function import(string $source): bool
    {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->willReturn($this->dir);
        $tools = $this->createMock(Tools::class);
        $tools->method('copyFromUntrustedSource')->willReturnCallback(
            static fn ($url, string $destination): bool => copy($source, $destination)
        );

        return (new ImageCopier($configuration, $tools, 1, $this->createMock(HookDispatcherInterface::class)))
            ->copyImg(self::CATEGORY_ID, null, 'https://example.com/image.png', 'categories', false);
    }

    private function createSource(): string
    {
        $path = $this->dir . uniqid('source_') . '.png';
        imagepng(imagecreatetruecolor(400, 300), $path);

        return $path;
    }
}

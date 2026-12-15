<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Import\Sample;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Import\Sample\SampleFileProvider;
use Symfony\Component\Filesystem\Filesystem;

class SampleFileProviderTest extends TestCase
{
    /**
     * @var string
     */
    private $rootDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rootDir = sys_get_temp_dir() . '/ps-import-sample-' . uniqid();
        (new Filesystem())->mkdir($this->rootDir . '/docs/csv_import');
        file_put_contents($this->rootDir . '/docs/csv_import/products_import.csv', "id;name\n");
        file_put_contents($this->rootDir . '/outside.csv', "secret\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->rootDir);
        parent::tearDown();
    }

    public function testSampleFileIsProvided(): void
    {
        $sampleFile = $this->createProvider()->getFile('products_import');

        self::assertNotNull($sampleFile);
        self::assertSame(
            realpath($this->rootDir . '/docs/csv_import/products_import.csv'),
            realpath($sampleFile->getPathname())
        );
    }

    public function testFileOutsideTheSampleDirectoryIsNotProvided(): void
    {
        self::assertNull($this->createProvider()->getFile('../../outside'));
    }

    private function createProvider(): SampleFileProvider
    {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->willReturn($this->rootDir);

        return new SampleFileProvider($configuration);
    }
}

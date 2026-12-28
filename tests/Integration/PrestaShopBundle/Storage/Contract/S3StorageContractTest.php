<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Storage\Contract;

use AsyncAws\S3\S3Client;
use League\Flysystem\AsyncAwsS3\AsyncAwsS3Adapter;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use Tests\Unit\PrestaShopBundle\Storage\Contract\AbstractStorageContractTestCase;

/**
 * An S3-compatible object storage, s3mock in the CI. Skipped unless STORAGE_TEST_S3_ENDPOINT is set, for instance:
 *
 *   docker run -d -p 127.0.0.1:9090:9090 adobe/s3mock:5.2.3
 *   STORAGE_TEST_S3_ENDPOINT=http://127.0.0.1:9090 vendor/bin/phpunit -c tests/Integration/phpunit.xml tests/Integration/PrestaShopBundle/Storage
 *
 * Each test works under its own prefix of the bucket.
 */
class S3StorageContractTest extends AbstractStorageContractTestCase
{
    private const BUCKET = 'prestashop-storage-contract';

    private static ?S3Client $client = null;

    private string $prefix;

    public static function setUpBeforeClass(): void
    {
        $endpoint = getenv('STORAGE_TEST_S3_ENDPOINT');
        if (!$endpoint) {
            return;
        }

        self::$client = new S3Client([
            'endpoint' => $endpoint,
            'region' => getenv('STORAGE_TEST_S3_REGION') ?: 'us-east-1',
            'accessKeyId' => getenv('STORAGE_TEST_S3_ACCESS_KEY') ?: 'test',
            'accessKeySecret' => getenv('STORAGE_TEST_S3_SECRET_KEY') ?: 'test',
            'pathStyleEndpoint' => true,
        ]);
        if (!self::$client->bucketExists(['Bucket' => self::BUCKET])->isSuccess()) {
            self::$client->createBucket(['Bucket' => self::BUCKET])->resolve();
        }
    }

    protected function setUp(): void
    {
        if (self::$client === null) {
            $this->markTestSkipped('Set STORAGE_TEST_S3_ENDPOINT to run the contract tests against an S3-compatible storage.');
        }
        $this->prefix = 'test_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (self::$client !== null) {
            $this->createFilesystem()->deleteDirectory('');
        }
    }

    protected function createFilesystem(): FilesystemOperator
    {
        return new Filesystem(new AsyncAwsS3Adapter(self::$client, self::BUCKET, $this->prefix));
    }

    public function testObjectsCarryTheContentTypeOfTheirExtensionAndSvgIsAnAttachment(): void
    {
        $this->createStorage()->write('looks-like-svg.txt', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->createPublicStorage()->write('drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->createPublicStorage()->write('image.png', 'content');

        $text = self::$client->headObject(['Bucket' => self::BUCKET, 'Key' => $this->prefix . '/looks-like-svg.txt']);
        $svg = self::$client->headObject(['Bucket' => self::BUCKET, 'Key' => $this->prefix . '/drawing.svg']);
        $png = self::$client->headObject(['Bucket' => self::BUCKET, 'Key' => $this->prefix . '/image.png']);

        $this->assertSame('text/plain', $text->getContentType());
        $this->assertSame('image/svg+xml', $svg->getContentType());
        $this->assertSame('attachment', $svg->getContentDisposition());
        $this->assertSame('image/png', $png->getContentType());
        $this->assertNull($png->getContentDisposition());
    }

    public function testCopyAndMoveGiveTheDestinationTheContentTypeOfItsExtension(): void
    {
        $storage = $this->createPublicStorage();
        $storage->write('drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $storage->write('upload.png', 'content');

        $storage->copy('drawing.svg', 'copy.png');
        $storage->move('upload.png', 'moved.svg');

        $png = self::$client->headObject(['Bucket' => self::BUCKET, 'Key' => $this->prefix . '/copy.png']);
        $svg = self::$client->headObject(['Bucket' => self::BUCKET, 'Key' => $this->prefix . '/moved.svg']);
        $this->assertSame('image/png', $png->getContentType());
        $this->assertNull($png->getContentDisposition());
        $this->assertSame('image/svg+xml', $svg->getContentType());
        $this->assertSame('attachment', $svg->getContentDisposition());
        $this->assertFalse($storage->fileExists('upload.png'));
    }
}

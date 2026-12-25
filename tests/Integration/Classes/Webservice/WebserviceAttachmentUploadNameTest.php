<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Webservice;

use Attachment;
use Db;
use Language;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use WebserviceException;
use WebserviceRequest;
use WebserviceSpecificManagementAttachments;

final class WebserviceAttachmentUploadNameTest extends TestCase
{
    private array $postBefore;
    private array $uploadBefore;
    private array $filesBefore;
    private array $idsBefore;

    protected function setUp(): void
    {
        $this->postBefore = $_POST;
        $this->uploadBefore = $_FILES;
        $this->filesBefore = glob(_PS_DOWNLOAD_DIR_ . '*') ?: [];
        $this->idsBefore = $this->getAttachmentIds();
        $_POST = [];
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBefore;
        $_FILES = $this->uploadBefore;
        foreach (array_diff($this->getAttachmentIds(), $this->idsBefore) as $id) {
            (new Attachment((int) $id))->delete();
        }
        foreach (array_diff(glob(_PS_DOWNLOAD_DIR_ . '*') ?: [], $this->filesBefore) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @dataProvider invalidNames
     */
    public function testInvalidNameIsRejectedBeforeChangingFilesOrRows(mixed $name, bool $replace): void
    {
        $attachment = $replace ? $this->createAttachment() : null;
        $ids = $this->getAttachmentIds();
        $files = glob(_PS_DOWNLOAD_DIR_ . '*') ?: [];
        $names = $attachment ? $attachment->name : [];
        $path = $attachment ? $attachment->getFilePath() : null;
        $fileHash = $path ? hash_file('sha256', $path) : null;
        $_POST['name'] = $name;

        $request = $this->createMock(WebserviceRequest::class);
        $request->urlSegment = ['attachments', 'file', $attachment ? $attachment->id : ''];
        $manager = new WebserviceSpecificManagementAttachments();
        $manager->setWsObject($request);

        try {
            $manager->executeFileAddAndEdit();
            $this->fail('Invalid upload names must be rejected.');
        } catch (WebserviceException $exception) {
            $this->assertSame(Response::HTTP_BAD_REQUEST, $exception->getStatus());
            $this->assertSame(2, $exception->getCode());
            $this->assertStringContainsString('must be a string', $exception->getMessage());
        }

        $this->assertSame($ids, $this->getAttachmentIds());
        $this->assertSame($files, glob(_PS_DOWNLOAD_DIR_ . '*') ?: []);
        if ($attachment) {
            $updated = new Attachment((int) $attachment->id);
            $this->assertSame($names, $updated->name);
            $this->assertSame($path, $updated->getFilePath());
            $this->assertFileExists($path);
            $this->assertSame($fileHash, hash_file('sha256', $path));
        }
    }

    public static function invalidNames(): iterable
    {
        $cases = [
            'language map' => [1 => 'English title', 2 => 'French title'],
            'nested map' => [1 => ['nested' => 'title']],
            'empty array' => [],
            'list' => ['title'],
            'language code map' => ['en' => 'English title', 'fr' => 'French title'],
            'integer' => 123,
            'boolean' => false,
            'object' => new stdClass(),
        ];
        foreach ($cases as $case => $value) {
            yield $case . ' creating' => [$value, false];
            yield $case . ' replacing' => [$value, true];
        }
    }

    private function createAttachment(): Attachment
    {
        $attachment = new Attachment();
        $attachment->file = sha1(uniqid('invalid_attachment_name_test', true));
        $attachment->file_name = 'existing.txt';
        $attachment->mime = 'text/plain';
        foreach (Language::getIDs(false) as $language) {
            $attachment->name[$language] = 'Existing title ' . $language;
        }
        file_put_contents(_PS_DOWNLOAD_DIR_ . $attachment->file, 'Existing content');
        $this->assertTrue($attachment->add());

        return $attachment;
    }

    private function getAttachmentIds(): array
    {
        return array_column(Db::getInstance()->executeS('SELECT id_attachment FROM `' . _DB_PREFIX_ . 'attachment` ORDER BY id_attachment'), 'id_attachment');
    }
}

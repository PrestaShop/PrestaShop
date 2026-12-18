<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Webservice;

use Attachment;
use Configuration;
use Db;
use ErrorException;
use Language;
use PHPUnit\Framework\TestCase;
use WebserviceRequest;
use WebserviceSpecificManagementAttachments;

final class WebserviceSpecificManagementAttachmentsTest extends TestCase
{
    private array $filesBefore;
    private array $postBefore;
    private array $uploadBefore;
    private array $attachmentIdsBefore;

    protected function setUp(): void
    {
        $this->filesBefore = glob(_PS_DOWNLOAD_DIR_ . '*') ?: [];
        $this->postBefore = $_POST;
        $this->uploadBefore = $_FILES;
        $this->attachmentIdsBefore = $this->getAttachmentIds();
        // The binary upload path reads an empty php://input stream in CLI.
        $_FILES = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBefore;
        $_FILES = $this->uploadBefore;
        foreach (array_diff($this->getAttachmentIds(), $this->attachmentIdsBefore) as $id) {
            (new Attachment((int) $id))->delete();
        }
        // Also remove a file uploaded before an exception prevented the model from being saved.
        foreach (array_diff(glob(_PS_DOWNLOAD_DIR_ . '*') ?: [], $this->filesBefore) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @dataProvider getUploadNames
     */
    public function testNewAttachmentGetsADefaultLanguageNameWithoutWarnings(?string $name): void
    {
        if (null !== $name) {
            $_POST['name'] = $name;
        }
        $this->upload();

        $newIds = array_values(array_diff($this->getAttachmentIds(), $this->attachmentIdsBefore));
        $this->assertCount(1, $newIds);
        $attachment = new Attachment((int) $newIds[0]);
        $defaultLanguage = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->assertSame($name ?? $attachment->file_name, $attachment->name[$defaultLanguage]);
        $this->assertFileExists($attachment->getFilePath());
    }

    public static function getUploadNames(): iterable
    {
        yield 'explicit name' => ['Attachment title'];
        yield 'file name fallback' => [null];
    }

    public function testReplacingAFilePreservesItsExistingName(): void
    {
        $attachment = $this->createAttachment();
        $newIds = array_values(array_diff($this->getAttachmentIds(), $this->attachmentIdsBefore));
        $nameBefore = $attachment->name;
        $fileBefore = $attachment->getFilePath();

        $_POST['name'] = 'Must not replace the existing title';
        $this->upload((int) $attachment->id);

        $updated = new Attachment((int) $attachment->id);
        $this->assertSame($nameBefore, $updated->name);
        $this->assertSame($newIds, array_values(array_diff($this->getAttachmentIds(), $this->attachmentIdsBefore)));
        $this->assertFileDoesNotExist($fileBefore);
        $this->assertFileExists($updated->getFilePath());
    }

    /**
     * @dataProvider getUploadNames
     */
    public function testReplacingAFileFillsAMissingDefaultLanguageName(?string $name): void
    {
        $defaultLanguage = (int) Configuration::get('PS_LANG_DEFAULT');
        $otherLanguages = array_values(array_diff(Language::getIDs(false), [$defaultLanguage]));
        if (!$otherLanguages) {
            $this->markTestSkipped('This regression requires two installed languages.');
        }

        $attachment = $this->createAttachment();
        $otherLanguage = (int) $otherLanguages[0];
        $otherNameBefore = $attachment->name[$otherLanguage];
        Db::getInstance()->delete('attachment_lang', 'id_attachment = ' . (int) $attachment->id . ' AND id_lang = ' . $defaultLanguage);
        $attachment->clearCache();
        $this->assertArrayNotHasKey($defaultLanguage, (new Attachment((int) $attachment->id))->name);

        if (null !== $name) {
            $_POST['name'] = $name;
        }
        $this->upload((int) $attachment->id);

        $updated = new Attachment((int) $attachment->id);
        $this->assertSame($name ?? $updated->file_name, $updated->name[$defaultLanguage]);
        $this->assertSame($otherNameBefore, $updated->name[$otherLanguage]);
    }

    private function createAttachment(): Attachment
    {
        $attachment = new Attachment();
        $attachment->file = sha1(uniqid('webservice_attachment_test', true));
        $attachment->file_name = 'existing.txt';
        $attachment->mime = 'text/plain';
        foreach (Language::getIDs(false) as $language) {
            $attachment->name[$language] = 'Existing title ' . $language;
        }
        file_put_contents(_PS_DOWNLOAD_DIR_ . $attachment->file, 'Existing content');
        $this->assertTrue($attachment->add());

        return $attachment;
    }

    private function upload(?int $id = null): void
    {
        $request = $this->createMock(WebserviceRequest::class);
        $request->urlSegment = ['attachments', 'file', $id ?? ''];
        $manager = new WebserviceSpecificManagementAttachments();
        $manager->setWsObject($request);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) && (E_WARNING === $severity || E_NOTICE === $severity)) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }

            return false;
        });
        try {
            $manager->executeFileAddAndEdit();
        } finally {
            restore_error_handler();
        }
    }

    private function getAttachmentIds(): array
    {
        return array_column(Db::getInstance()->executeS('SELECT id_attachment FROM `' . _DB_PREFIX_ . 'attachment` ORDER BY id_attachment'), 'id_attachment');
    }
}

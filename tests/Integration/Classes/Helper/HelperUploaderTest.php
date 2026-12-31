<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use AdminController;
use Context;
use HelperUploader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

final class HelperUploaderTest extends TestCase
{
    public function testMultipleUploaderExposesRemainingCapacityAndTranslatedLimit(): void
    {
        $page = $this->renderUploader(true, [['type' => 'file']], 3);
        $uploader = $page->filter('.js-simple-uploader');

        $this->assertCount(1, $uploader);
        $this->assertSame('2', $uploader->attr('data-remaining-files'));
        $this->assertSame(
            Context::getContext()->getTranslator()->trans('You can upload a maximum of %s files', [3]),
            $uploader->attr('data-limit-message')
        );
        $this->assertCount(1, $uploader->filter('input#document-upload[type="file"][name="documents[]"][multiple]'));
        $this->assertCount(1, $uploader->filter('input#document-upload-name[readonly]'));
        $this->assertCount(1, $uploader->filter('button#document-upload-selectbutton'));
    }

    public function testSingleUploaderWithoutLimitKeepsTheDownloadLink(): void
    {
        $downloadUrl = '/download?id=7&version=2';
        $page = $this->renderUploader(false, [['download_url' => $downloadUrl]]);
        $uploader = $page->filter('.js-simple-uploader');

        $this->assertCount(1, $uploader);
        $this->assertNull($uploader->attr('data-remaining-files'));
        $this->assertNull($uploader->attr('data-limit-message'));
        $this->assertCount(1, $uploader->filter('input#document-upload[type="file"][name="documents"]:not([multiple])'));
        $this->assertSame($downloadUrl, $uploader->filter('a')->attr('href'));
    }

    public function testReachedLimitReplacesThePickerWithAWarning(): void
    {
        $page = $this->renderUploader(true, [['type' => 'file']], 1);

        $this->assertCount(1, $page->filter('.alert-warning'));
        $this->assertCount(0, $page->filter('.js-simple-uploader, input[type="file"], button'));
    }

    private function renderUploader(bool $multiple, array $files, ?int $maxFiles = null): Crawler
    {
        $context = Context::getContext()->cloneContext();
        $context->controller = $this->createStub(AdminController::class);
        $context->smarty = clone $context->smarty;
        $context->smarty->setTemplateDir([
            _PS_BO_ALL_THEMES_DIR_ . 'default/template',
            _PS_OVERRIDE_DIR_ . 'controllers/admin/templates',
        ]);

        $uploader = new HelperUploader('documents');
        $uploader->setContext($context)
            ->setId('document-upload')
            ->setMultiple($multiple)
            ->setFiles($files)
            ->setMaxFiles($maxFiles);

        $page = new Crawler($uploader->render());
        $this->assertCount(0, $page->filter('script'));

        return $page;
    }
}

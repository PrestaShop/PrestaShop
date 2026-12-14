<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Unit\Core\MailTemplate;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Language\LanguageInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\MailTemplateInterface;
use PrestaShop\PrestaShop\Core\MailTemplate\Transformation\HTMLToTextTransformation;

class HTMLToTextTransformationTest extends TestCase
{
    public function testConstructor()
    {
        $transformation = new HTMLToTextTransformation();
        $this->assertEquals(MailTemplateInterface::TXT_TYPE, $transformation->getType());
    }

    public function testSetters()
    {
        $transformation = new HTMLToTextTransformation();

        $languageMock = $this->getMockBuilder(LanguageInterface::class)
            ->disableOriginalConstructor()
            ->getMock()
        ;
        $this->assertEquals($transformation, $transformation->setLanguage($languageMock));
    }

    public function testApply()
    {
        $htmlTemplate = file_get_contents(realpath(__DIR__ . '/../../Resources/mails/html/account.html'));
        $txtTemplate = file_get_contents(realpath(__DIR__ . '/../../Resources/mails/txt/account.txt'));

        $transformation = new HTMLToTextTransformation();
        $transformedTemplate = $transformation->apply($htmlTemplate, []);
        $this->assertEquals($txtTemplate, $transformedTemplate);
    }

    public function testApplyWithEmptyContent(): void
    {
        $transformation = new HTMLToTextTransformation();
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_WARNING | E_USER_WARNING);

        try {
            $transformedTemplate = $transformation->apply('', []);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings, 'Transforming empty content must not emit PHP warnings.');
        $this->assertSame(PHP_EOL, $transformedTemplate);
    }
}

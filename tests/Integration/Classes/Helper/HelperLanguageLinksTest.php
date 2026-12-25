<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use AdminController;
use Context;
use HelperForm;
use HelperOptions;
use Language;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Integration\Utility\ContextMocker;

/**
 * The legacy forms switch language with "javascript:" links. A strict Content-Security-Policy stops the browser
 * from following them, so js/admin.js reads the language id from the clicked link. Both sides have to match.
 */
final class HelperLanguageLinksTest extends TestCase
{
    private const LANGUAGES = [
        1 => ['id_lang' => 1, 'name' => 'English', 'iso_code' => 'en', 'locale' => 'en-US', 'is_default' => 1],
        12 => ['id_lang' => 12, 'name' => 'French', 'iso_code' => 'fr', 'locale' => 'fr-FR', 'is_default' => 0],
    ];

    private ContextMocker $contextMocker;
    private array $templateDirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contextMocker = (new ContextMocker())->mockContext();
        $context = Context::getContext();
        $context->controller = $this->createStub(AdminController::class);
        $this->templateDirs = $context->smarty->getTemplateDir();
        $context->smarty->setTemplateDir(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template');
        // HelperOptions takes the languages from here
        (new ReflectionProperty(Language::class, '_LANGUAGES'))->setValue(null, self::LANGUAGES);
    }

    protected function tearDown(): void
    {
        Language::resetCache();
        Context::getContext()->smarty->setTemplateDir($this->templateDirs);
        $this->contextMocker->resetContext();

        parent::tearDown();
    }

    public function testClickHandlerReadsFormLinks(): void
    {
        $helper = new HelperForm();
        // The template of the stores page extends the default one and adds language links of its own
        $helper->override_folder = 'stores/';
        $helper->languages = self::LANGUAGES;
        $helper->default_form_language = 1;
        $helper->fields_value = ['note' => [1 => '', 12 => ''], 'days' => [1 => 'Monday']];

        $html = $helper->generateForm([['form' => [
            'input' => [
                ['type' => 'text', 'name' => 'name', 'lang' => true],
                ['type' => 'textarea', 'name' => 'note', 'lang' => true],
            ],
            'hours' => [],
        ]]]);

        $this->assertClickHandlerReadsLinks(3, $html);
    }

    public function testClickHandlerReadsOptionLinks(): void
    {
        $html = (new HelperOptions())->generateOptions(['general' => [
            'image' => '',
            'fields' => [
                'TEST_TEXT' => ['type' => 'textLang'],
                'TEST_TEXTAREA' => ['type' => 'textareaLang'],
            ],
        ]]);

        $this->assertClickHandlerReadsLinks(2, $html);
    }

    public function testClickHandlerReadsCartRuleLinks(): void
    {
        $context = Context::getContext();
        $template = $context->smarty->createTemplate('controllers/cart_rules/informations.tpl', $context->smarty);
        $template->assign([
            'languages' => self::LANGUAGES,
            'id_lang_default' => 1,
            'currentTab' => $context->controller,
            'currentObject' => null,
        ]);

        $this->assertClickHandlerReadsLinks(1, $template->fetch());
    }

    /**
     * Every language has its own copy of a field, each with a dropdown that lists all languages.
     */
    private function assertClickHandlerReadsLinks(int $numberOfFields, string $html): void
    {
        preg_match('#(/\^javascript:hideOtherLanguage.+/)\.exec\(#', file_get_contents(_PS_ROOT_DIR_ . '/js/admin.js'), $handler);
        $this->assertNotEmpty($handler, 'js/admin.js does not read the language links');

        $dropdowns = (new Crawler($html))->filter('.translatable-field .dropdown-menu')->each(
            static fn (Crawler $dropdown): array => array_combine(
                $dropdown->filter('a')->extract(['_text']),
                preg_replace($handler[1], '$1', $dropdown->filter('a')->extract(['href']))
            )
        );

        $this->assertSame(
            array_fill(0, $numberOfFields * count(self::LANGUAGES), ['English' => '1', 'French' => '12']),
            $dropdowns
        );
    }
}

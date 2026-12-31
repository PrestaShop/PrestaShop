<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use Context;
use DOMDocument;
use DOMElement;
use HelperList;
use PHPUnit\Framework\TestCase;

/**
 * The row actions of the legacy lists are handled by js/admin.js, which reads their data attributes: a strict Content
 * Security Policy blocks inline event handlers.
 */
class HelperListRowActionsTest extends TestCase
{
    // Escaped for a JavaScript string, then for HTML, as HelperList::displayDeleteLink() does
    private const CONFIRM = 'Delete selected item?\n\nName: It\&#039;s &lt;b&gt;';
    private const LINK = "index.php?controller=AdminDummy&id_dummy=7&name=it's";
    private const OTHER_LINK = 'index.php?controller=AdminDummy&id_dummy=7&noimage=1';

    private array $templateDirs;

    protected function setUp(): void
    {
        parent::setUp();

        $smarty = Context::getContext()->smarty;
        $this->templateDirs = $smarty->getTemplateDir();
        $smarty->setTemplateDir(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template');
    }

    protected function tearDown(): void
    {
        Context::getContext()->smarty->setTemplateDir($this->templateDirs);

        parent::tearDown();
    }

    /**
     * @dataProvider getRowActions
     */
    public function testRowActionRendersDataAttributesWithoutInlineHandler(
        string $template,
        array $variables,
        array $expectedAttributes
    ): void {
        $link = $this->renderLink($template, $variables);

        $this->assertFalse($link->hasAttribute('onclick'));

        $attributes = [];
        foreach ($link->attributes as $attribute) {
            if (str_starts_with($attribute->name, 'data-list-action-')) {
                $attributes[substr($attribute->name, strlen('data-list-action-'))] = $attribute->value;
            }
        }
        // The labels are translated
        unset($attributes['yes'], $attributes['no']);

        $this->assertSame($expectedAttributes, $attributes);
    }

    public static function getRowActions(): iterable
    {
        yield 'delete' => [
            'list_action_delete.tpl',
            ['confirm' => self::CONFIRM, 'href' => self::LINK],
            ['link' => self::LINK, 'confirm' => self::CONFIRM, 'cancel-link' => '#'],
        ];
        yield 'delete without confirmation does nothing' => [
            'list_action_delete.tpl',
            ['confirm' => '', 'href' => self::LINK],
            ['link' => ''],
        ];
        yield 'duplicate' => [
            'list_action_duplicate.tpl',
            ['confirm' => self::CONFIRM, 'location_ok' => self::LINK, 'location_ko' => self::OTHER_LINK],
            ['link' => self::LINK, 'confirm' => self::CONFIRM, 'cancel-link' => self::OTHER_LINK],
        ];
        yield 'duplicate without confirmation' => [
            'list_action_duplicate.tpl',
            ['confirm' => '', 'location_ok' => self::LINK, 'location_ko' => self::OTHER_LINK],
            ['link' => self::OTHER_LINK],
        ];
        // The confirmation of these two is already escaped for HTML by the caller, if needed
        yield 'enable' => [
            'list_action_enable.tpl',
            ['confirm' => 'Sure, &quot;really&quot;?', 'enabled' => true, 'url_enable' => self::LINK],
            ['native-confirm' => 'Sure, "really"?'],
        ];
        yield 'enable without confirmation' => [
            'list_action_enable.tpl',
            ['enabled' => true, 'url_enable' => self::LINK],
            [],
        ];
        yield 'create a supply order from a template' => [
            'list_action_supply_order_create_from_template.tpl',
            ['confirm' => 'Sure, "really"?', 'href' => self::LINK],
            ['native-confirm' => 'Sure, "really"?'],
        ];
    }

    private function renderLink(string $template, array $variables): DOMElement
    {
        $tpl = (new HelperList())->createTemplate($template);
        $tpl->assign($variables + ['action' => 'Action']);

        $document = new DOMDocument();
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $tpl->fetch() . '</body></html>'
        );

        return $document->getElementsByTagName('a')->item(0);
    }
}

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
use DOMXPath;
use HelperList;
use PHPUnit\Framework\TestCase;

/**
 * Checks the markup of the bulk actions menu rendered by the legacy list footers: the behavior of the links is
 * carried by data attributes read by js/admin.js, so they must not rely on inline event handlers.
 */
class HelperListBulkActionsTest extends TestCase
{
    // Distinct values, so the test tells which of them each attribute is built from
    private const LIST_ID = 'fixture_list';
    private const TABLE = 'fixture_table';
    private const CONFIRM_TEXT = 'Delete "selected" items & <all> l\'élément? (100% \\ sure)';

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
     * @dataProvider getListFooters
     */
    public function testBulkActionsMenuRendersDataAttributesWithoutInlineHandlers(
        string $overrideFolder,
        string $expectedTemplate,
        string $expectedBoxName
    ): void {
        $helper = new HelperList();
        // Same template resolution as a legacy controller, whose override folder is its template folder
        $helper->override_folder = $overrideFolder;
        $template = $helper->createTemplate('list_footer.tpl');
        $this->assertSame(
            realpath(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template/' . $expectedTemplate),
            realpath($template->source->filepath)
        );

        $template->assign([
            'bulk_actions' => [
                'delete' => ['text' => 'Delete selected', 'confirm' => self::CONFIRM_TEXT, 'icon' => 'icon-trash'],
                'divider' => ['text' => 'divider'],
                'enableSelection' => ['text' => 'Enable selection', 'icon' => 'icon-power-off'],
                'archiveSelection' => ['text' => 'Archive selection', 'confirm' => ''],
            ],
            'has_bulk_actions' => true,
            'hide_bulk_actions_btn' => false,
            'list_id' => self::LIST_ID,
            'table' => self::TABLE,
            'simple_header' => true,
            'list_total' => 0,
            'pagination' => [20],
            'selected_pagination' => 20,
            'page' => 1,
            'total_pages' => 1,
            'toolbar_btn' => [],
            'token' => 'fixture_token',
        ]);
        $links = $this->getBulkActionsMenuLinks($template->fetch());

        // Select all, unselect all and the three actions, the divider has no link
        $this->assertCount(5, $links);
        foreach ($links as $link) {
            $this->assertFalse($link->hasAttribute('onclick'), 'A bulk actions menu link has an inline onclick handler');
        }

        $this->assertSame([$expectedBoxName], $this->getAttributeValues($links, 'data-legacy-bulk-select'));
        $this->assertSame([$expectedBoxName], $this->getAttributeValues($links, 'data-legacy-bulk-unselect'));

        $confirmations = [];
        foreach ($links as $link) {
            if ($link->hasAttribute('data-legacy-bulk-action')) {
                $confirmations[$link->getAttribute('data-legacy-bulk-action')] = $link->hasAttribute('data-legacy-bulk-confirm')
                    ? $link->getAttribute('data-legacy-bulk-confirm')
                    : null;
            }
        }
        // A missing confirmation renders no attribute (null), an empty one an empty attribute
        $this->assertSame([
            'submitBulkdelete' . self::TABLE => self::CONFIRM_TEXT,
            'submitBulkenableSelection' . self::TABLE => null,
            'submitBulkarchiveSelection' . self::TABLE => '',
        ], $confirmations);
    }

    public static function getListFooters(): iterable
    {
        yield 'default footer, for a controller without override' => [
            'specific_price_rule/',
            'helpers/list/list_footer.tpl',
            self::LIST_ID . 'Box[]',
        ];
        yield 'countries footer' => [
            'countries/',
            'controllers/countries/helpers/list/list_footer.tpl',
            self::LIST_ID . 'Box[]',
        ];
        // This footer names the checkboxes after the table, not the list id
        yield 'tax rules footer' => [
            'tax_rules/',
            'controllers/tax_rules/helpers/list/list_footer.tpl',
            self::TABLE . 'Box[]',
        ];
    }

    /**
     * @return DOMElement[]
     */
    private function getBulkActionsMenuLinks(string $html): array
    {
        $document = new DOMDocument();
        // The footer is a fragment closing tags opened by the list header: the parser errors it raises are expected
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        $links = (new DOMXPath($document))->query(
            '//div[contains(concat(" ", normalize-space(@class), " "), " bulk-actions ")]'
            . '//ul[contains(concat(" ", normalize-space(@class), " "), " dropdown-menu ")]//a'
        );

        return iterator_to_array($links);
    }

    /**
     * @param DOMElement[] $links
     *
     * @return string[]
     */
    private function getAttributeValues(array $links, string $attribute): array
    {
        $values = [];
        foreach ($links as $link) {
            if ($link->hasAttribute($attribute)) {
                $values[] = $link->getAttribute($attribute);
            }
        }

        return $values;
    }
}

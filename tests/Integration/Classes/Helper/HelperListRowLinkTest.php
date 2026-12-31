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
use Link;
use PHPUnit\Framework\TestCase;

class HelperListRowLinkTest extends TestCase
{
    private const CURRENT_INDEX = "index.php?controller=AdminDummy&filter=it's";
    private const TOKEN = 'a-token';

    private array $templateDirs;

    private ?Link $link;

    protected function setUp(): void
    {
        parent::setUp();

        $context = Context::getContext();
        $this->templateDirs = $context->smarty->getTemplateDir();
        $this->link = $context->link;
        $context->smarty->setTemplateDir(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template');
    }

    protected function tearDown(): void
    {
        $context = Context::getContext();
        $context->smarty->setTemplateDir($this->templateDirs);
        $context->link = $this->link;

        parent::tearDown();
    }

    /**
     * @dataProvider getTemplates
     */
    public function testRowLinkIsNotAnInlineHandler(string $template, array $row, string $expectedLink): void
    {
        $cell = $this->renderCell($template, $row);

        $this->assertSame($expectedLink, $cell->getAttribute('data-row-link'));
        $this->assertFalse($cell->hasAttribute('onclick'));
    }

    public static function getTemplates(): iterable
    {
        $index = self::CURRENT_INDEX;
        $token = '&token=' . self::TOKEN;

        yield 'link given by the row' => [
            'helpers/list/list_content.tpl',
            ['link' => 'index.php?name=it\'s "quoted" & <b>&amp;'],
            'index.php?name=it\'s "quoted" & <b>&amp;',
        ];
        yield 'link built by the shared template' => [
            'helpers/list/list_content.tpl', [], $index . '&id_dummy=7&updatedummy&page=2' . $token,
        ];
        yield 'tabs' => [
            'controllers/tabs/helpers/list/list_content.tpl', [], $index . '&id_dummy=7&detailsdummy' . $token,
        ];
        yield 'shops' => [
            'controllers/shop/helpers/list/list_content.tpl', [], $index . '&shop_id=7&updatedummy' . $token,
        ];
        yield 'tax rules' => [
            'controllers/tax_rules/helpers/list/list_content.tpl', [], $index . '&id_dummy=7&updatedummy' . $token,
        ];
        yield 'carriers' => [
            'controllers/carriers/helpers/list/list_content.tpl', [], 'index.php?controller=AdminCarrierWizard&id_dummy=7',
        ];
    }

    /**
     * @dataProvider getCellsWithoutLink
     */
    public function testCellWithoutRowLink(array $params, bool $noLink): void
    {
        $cell = $this->renderCell('helpers/list/list_content.tpl', [], $params, $noLink);

        $this->assertFalse($cell->hasAttribute('data-row-link'));
        $this->assertFalse($cell->hasAttribute('onclick'));
    }

    public static function getCellsWithoutLink(): iterable
    {
        yield 'list without links' => [[], true];
        yield 'column with remove_onclick' => [['remove_onclick' => true], false];
    }

    private function renderCell(string $template, array $row = [], array $params = [], bool $noLink = false): DOMElement
    {
        $context = Context::getContext();
        $context->link = $this->createMock(Link::class);
        $context->link->method('getAdminLink')->willReturnCallback(
            static fn (string $controller, bool $withToken, array $route, array $query): string => 'index.php?' . http_build_query(['controller' => $controller] + $query)
        );

        $content = $context->smarty->createTemplate($template, $context->smarty);
        $content->assign([
            'link' => $context->link,
            'list' => [['id_dummy' => 7, 'name' => 'Dummy'] + $row],
            'fields_display' => ['name' => $params],
            'identifier' => 'id_dummy',
            'table' => 'dummy',
            'list_id' => 'dummy',
            'token' => self::TOKEN,
            'current_index' => self::CURRENT_INDEX,
            'page' => 2,
            'view' => false,
            'no_link' => $noLink,
            'id_category' => 0,
            'position_identifier' => false,
            'position_group_identifier' => false,
            'order_by' => 'name',
            'order_way' => 'ASC',
            'color_on_bg' => false,
            'bulk_actions' => [],
            'has_bulk_actions' => false,
            'has_actions' => false,
            'actions' => [],
            'list_skip_actions' => [],
            'multishop_active' => false,
            'shop_link_type' => false,
        ]);

        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML('<table>' . $content->fetch() . '</table>'));
        $cells = $document->getElementsByTagName('td');
        $this->assertCount(1, $cells);

        return $cells->item(0);
    }
}

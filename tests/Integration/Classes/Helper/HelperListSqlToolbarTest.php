<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use HelperList;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Integration\Utility\ContextMockerTrait;

final class HelperListSqlToolbarTest extends TestCase
{
    use ContextMockerTrait;

    private array $templateDirs;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockContext();
        $smarty = self::getContext()->smarty;
        $this->templateDirs = $smarty->getTemplateDir();
        $smarty->setTemplateDir(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template');
    }

    protected function tearDown(): void
    {
        self::getContext()->smarty->setTemplateDir($this->templateDirs);
        self::resetContext();
        parent::tearDown();
    }

    public function testSqlActionsReferToTheirListWithoutInlineScript(): void
    {
        $header = $this->renderList('SELECT 1 LIMIT 10');
        self::assertCount(1, $header->filter('#list_leadin_carrier'));
        self::assertSame('SELECT 1 LIMIT 10', $header->filter('#sql_form_carrier input[name=sql]')->attr('value'));
        foreach (['show', 'export'] as $action) {
            $link = $header->filter(".js-$action-sql-query");
            self::assertCount(1, $link);
            self::assertSame('carrier', $link->attr('data-list-id'));
            self::assertSame('#', $link->attr('href'));
            self::assertNull($link->attr('onclick'));
        }
    }

    public function testListWithoutQueryOmitsBothActions(): void
    {
        $header = $this->renderList('');
        self::assertCount(1, $header->filter('.process-icon-refresh'));
        self::assertCount(0, $header->filter('.js-show-sql-query, .js-export-sql-query'));
    }

    private function renderList(string $sql): Crawler
    {
        $helper = new HelperList();
        $helper->table = 'carrier';
        $helper->identifier = 'id_carrier';
        $helper->tpl_vars = ['link' => self::getContext()->link];
        $helper->toolbar_btn = ['new' => ['desc' => 'Add carrier', 'href' => '#']];
        $helper->sql = $sql;

        return new Crawler($helper->generateList([], ['id_carrier' => ['title' => 'ID']]));
    }
}

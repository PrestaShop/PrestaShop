<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Classes\Smarty;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smarty;

final class HelperListPaginationTest extends TestCase
{
    public static function footers(): iterable
    {
        yield 'default' => ['helpers/list/list_footer.tpl'];
        yield 'countries' => ['controllers/countries/helpers/list/list_footer.tpl'];
        yield 'tax rules' => ['controllers/tax_rules/helpers/list/list_footer.tpl'];
    }

    #[DataProvider('footers')]
    public function testFooterProvidesPaginationDataWithoutBindingHandlers(string $path): void
    {
        $smarty = new Smarty();
        $smarty->registerPlugin('function', 'l', static fn (array $params): string => $params['s']);
        $smarty->registerPlugin('function', 'hook', static fn (): string => '');
        foreach (['intval', 'ucfirst', 'htmlentities'] as $modifier) {
            $smarty->registerPlugin('modifier', $modifier, $modifier);
        }
        $smarty->assign([
            'list_id' => 'demo_list',
            'table' => 'demo',
            'page' => 2,
            'total_pages' => 6,
            'list_total' => 110,
            'selected_pagination' => 20,
            'pagination' => [20, 50],
            'simple_header' => false,
            'bulk_actions' => [],
            'toolbar_btn' => [],
            'token' => '',
        ]);

        $smarty->setCompileDir(_PS_CACHE_DIR_ . 'tests/helper-list');
        $footer = $smarty->fetch('file:' . _PS_ROOT_DIR_ . '/admin-dev/themes/default/template/' . $path);
        $document = new DOMDocument();
        $document->loadHTML('<form><div><div><table>' . $footer);
        $xpath = new DOMXPath($document);

        // A footer must never rebind the controls of lists rendered before it.
        self::assertSame(0, $xpath->query('//script')->length);
        self::assertSame(0, $xpath->query('//a[starts-with(@href, "javascript:")]')->length);
        $controls = '//a[contains(concat(" ", @class, " "), " js-helper-list-pagination ") and @data-list-id="demo_list"]';
        self::assertSame(2, $xpath->query($controls . '[@data-items]')->length);
        self::assertSame(8, $xpath->query($controls . '[@data-page]')->length);
        self::assertSame(1, $xpath->query('//input[@name="demo_list_pagination" and @value="20"]')->length);
    }
}

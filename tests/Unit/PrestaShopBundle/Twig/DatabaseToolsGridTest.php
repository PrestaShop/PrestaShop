<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

class DatabaseToolsGridTest extends TestCase
{
    public function testOnlyDatabaseToolsAreHidden(): void
    {
        $template = dirname(__DIR__, 4) . '/src/PrestaShopBundle/Resources/views/Admin/Common/Grid/Blocks/grid_actions.html.twig';
        $twig = new Environment(new ArrayLoader([
            'actions' => file_get_contents($template),
            '@PrestaShop/Admin/Common/Grid/Actions/Grid/simple.html.twig' => '{{ action.id }}',
            '@PrestaShop/Admin/Helpers/bootstrap_popup.html.twig' => '{% block content %}{% endblock %}',
        ]));
        $twig->addFilter(new TwigFilter('trans', static fn (string $text): string => $text));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => $route));
        $disabled = false;
        $twig->addFunction(new TwigFunction('constant', static function (string $name) use (&$disabled): bool {
            self::assertSame('_PS_DISABLE_BO_DATABASE_TOOLS_', $name);

            return $disabled;
        }));
        $grid = ['id' => 'test', 'actions' => ['grid' => [
            ['type' => 'simple', 'id' => 'common_show_query'],
            ['type' => 'simple', 'id' => 'common_export_sql_manager'],
            ['type' => 'simple', 'id' => 'export_csv'],
        ]]];

        $before = $twig->render('actions', ['grid' => $grid]);
        $disabled = true;
        $after = $twig->render('actions', ['grid' => $grid]);

        foreach (['common_show_query', 'common_export_sql_manager', 'admin_sql_requests_create'] as $action) {
            self::assertStringContainsString($action, $before);
            self::assertStringNotContainsString($action, $after);
        }
        self::assertStringContainsString('export_csv', $after);
        array_pop($grid['actions']['grid']);
        self::assertSame('', trim($twig->render('actions', ['grid' => $grid])));
    }
}

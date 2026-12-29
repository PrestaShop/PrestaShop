<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use Context;
use HelperForm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Tools;

final class HelperFormGroupTest extends TestCase
{
    public function testGroupControlsRenderWithoutInlineHandlers(): void
    {
        $helper = new HelperForm();
        $helper->override_folder = 'groups/';
        $helper->table = 'group';
        $helper->identifier = 'id_group';
        $helper->id = 1;
        // Isolate the Groups override from the shared form and category tree scripts.
        $helper->first_call = false;
        $helper->tpl_vars['categoryTreeView'] = '';
        $inputs = [
            [
                'type' => 'group_discount_category',
                'name' => 'reduction',
                'values' => [['id_category' => 7, 'path' => 'Hats', 'reduction' => 5]],
            ],
            [
                'type' => 'modules',
                'name' => 'auth_modules',
                'values' => [
                    'auth_modules' => [(object) ['id' => 3, 'name' => 'example', 'displayName' => 'Example']],
                    'unauth_modules' => [],
                ],
            ],
        ];

        $smarty = Context::getContext()->smarty;
        $templateDirs = $smarty->getTemplateDir();
        try {
            $smarty->setTemplateDir(_PS_ROOT_DIR_ . '/admin-dev/themes/default/template');
            $form = new Crawler($helper->generateForm([['form' => ['input' => $inputs]]]));
        } finally {
            $smarty->setTemplateDir($templateDirs);
        }

        $this->assertCount(0, $form->filter('script, [onclick]'));
        $table = $form->filter('#group_discount_category_table');
        $this->assertSame((string) Tools::getAdminTokenLite('AdminGroups'), $table->attr('data-token'));
        foreach (['data-duplicate-message', 'data-discount-label', 'data-percent-label', 'data-delete-label'] as $attribute) {
            $this->assertNotEmpty($table->attr($attribute), $attribute);
        }
        $this->assertCount(1, $table->filter('a.js-delete-category-reduction'));
        $this->assertSame('5', $table->filter('input[name="category_reduction[7]"]')->attr('value'));
        $this->assertCount(1, $form->filter('#group_discount_category_fancybox button.js-add-category-reduction'));
        $this->assertSame('3', $form->filter('#authorized-modules input[name="modulesBoxAuth[]"]')->attr('value'));
    }
}

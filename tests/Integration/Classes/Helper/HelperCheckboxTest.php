<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Classes\Helper;

use Context;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

final class HelperCheckboxTest extends TestCase
{
    public function testGroupSelectorTargetsGroupCheckboxes(): void
    {
        $template = Context::getContext()->smarty->createTemplate(
            _PS_ROOT_DIR_ . '/admin-dev/themes/default/template/helpers/form/form_group.tpl'
        );
        $template->assign([
            'groups' => [
                ['id_group' => 1, 'name' => 'Visitors'],
                ['id_group' => 2, 'name' => 'Guests'],
            ],
            'fields_value' => ['groupBox_1' => false, 'groupBox_2' => true],
        ]);

        $form = new Crawler($template->fetch());
        self::assertCount(0, $form->filter('[onclick]'));
        self::assertSame('groupBox[]', $form->filter('input[name="checkme"]')->attr('data-check-all-name'));
        self::assertCount(2, $form->filter('input[name="groupBox[]"]'));
        self::assertSame('2', $form->filter('input[name="groupBox[]"][checked]')->attr('value'));
    }

    public function testRequiredFieldsSelectorTargetsOptionalFields(): void
    {
        $template = Context::getContext()->smarty->createTemplate(
            _PS_ROOT_DIR_ . '/admin-dev/themes/default/template/helpers/required_fields.tpl'
        );
        $template->assign([
            'current' => 'index.php',
            'token' => 'test',
            'table_fields' => ['id', 'company', 'phone'],
            'required_class_fields' => ['id'],
            'required_fields' => ['phone'],
        ]);

        $panel = new Crawler($template->fetch());
        self::assertCount(0, $panel->filter('[onclick]'));
        self::assertCount(1, $panel->filter('button.js-toggle-required-fields[type="button"][aria-expanded="false"]'));
        self::assertSame('fieldsBox[]', $panel->filter('input[name="checkme"]')->attr('data-check-all-name'));
        self::assertSame(['company', 'phone'], $panel->filter('input[name="fieldsBox[]"]')->extract(['value']));
        self::assertSame('phone', $panel->filter('input[name="fieldsBox[]"][checked]')->attr('value'));
    }
}

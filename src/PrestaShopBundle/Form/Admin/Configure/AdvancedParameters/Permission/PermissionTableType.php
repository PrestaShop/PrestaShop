<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\AdvancedParameters\Permission;

use PrestaShopBundle\Form\DataTransformer\JsonListDataTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Table of permission checkboxes. Its value is the list of the changed rows, submitted as one JSON field:
 * one input per checkbox would exceed the max_input_vars limit of PHP on shops with many modules.
 */
final class PermissionTableType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new JsonListDataTransformer());
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $changedRows = [];
        foreach ($form->getData() ?? [] as $changedRow) {
            if (is_array($changedRow) && is_int($changedRow[$options['row_id_name']] ?? null)) {
                $changedRows[$changedRow[$options['row_id_name']]] = $changedRow;
            }
        }

        $rows = [];
        foreach ($options['rows'] as $row) {
            $row['checked'] = array_merge(
                $row['permissions'],
                array_intersect_key($changedRows[$row['id']] ?? [], $options['columns'])
            );
            $rows[] = $row;
        }

        $view->vars['columns'] = $options['columns'];
        $view->vars['column_helps'] = $options['column_helps'];
        $view->vars['rows'] = $rows;
        $view->vars['row_id_name'] = $options['row_id_name'];
        $view->vars['title'] = $options['title'];
        $view->vars['empty_message'] = $options['empty_message'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired(['columns', 'row_id_name', 'title', 'empty_message'])
            ->setDefaults([
                'column_helps' => [],
                'rows' => [],
            ])
            ->setAllowedTypes('row_id_name', 'string')
            ->setAllowedTypes('title', 'string')
            ->setAllowedTypes('empty_message', 'string')
            ->setAllowedTypes('columns', 'string[]')
            ->setAllowedTypes('column_helps', 'string[]')
            ->setAllowedTypes('rows', 'array[]')
            ->setInfo('columns', 'Labels indexed by permission')
            ->setInfo('column_helps', 'Tooltips of the column headers, indexed by permission')
            ->setInfo('rows', 'Each row has an id, parentId (null without parent), level, label, and two arrays indexed by permission: permissions (granted or not) and editable')
        ;
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'permission_table';
    }
}

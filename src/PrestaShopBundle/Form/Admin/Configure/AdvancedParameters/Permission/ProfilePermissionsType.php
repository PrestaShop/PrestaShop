<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Form\Admin\Configure\AdvancedParameters\Permission;

use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Form\Admin\Type\TranslatorAwareType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Permissions of one profile on the back office tabs and on the modules
 */
final class ProfilePermissionsType extends TranslatorAwareType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('tab_permissions', PermissionTableType::class, [
                'title' => $this->trans('Menu', 'Admin.Advparameters.Feature'),
                'empty_message' => $this->trans('No menu', 'Admin.Advparameters.Feature'),
                'row_id_name' => 'tabId',
                'rows' => $options['tab_rows'],
                'columns' => [
                    Permission::CREATE => $this->trans('Create', 'Admin.Actions'),
                    Permission::READ => $this->trans('Read', 'Admin.Actions'),
                    Permission::UPDATE => $this->trans('Update', 'Admin.Actions'),
                    Permission::DELETE => $this->trans('Delete', 'Admin.Actions'),
                ],
            ])
            ->add('module_permissions', PermissionTableType::class, [
                'title' => $this->trans('Modules', 'Admin.Global'),
                'empty_message' => $this->trans('No module', 'Admin.Advparameters.Feature'),
                'row_id_name' => 'moduleId',
                'rows' => $options['module_rows'],
                'columns' => [
                    Permission::READ => $this->trans('Read', 'Admin.Actions'),
                    Permission::UPDATE => $this->trans('Update', 'Admin.Actions'),
                    Permission::DELETE => $this->trans('Delete', 'Admin.Actions'),
                ],
                'column_helps' => [
                    Permission::READ => $this->trans('See the module in the module manager', 'Admin.Advparameters.Help'),
                    Permission::UPDATE => $this->trans('Configure the module', 'Admin.Advparameters.Help'),
                    Permission::DELETE => $this->trans('Uninstall the module', 'Admin.Advparameters.Help'),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'tab_rows' => [],
                'module_rows' => [],
                'form_theme' => '@PrestaShop/Admin/Configure/AdvancedParameters/Permission/FormTheme/permission_table.html.twig',
            ])
            ->setAllowedTypes('tab_rows', 'array[]')
            ->setAllowedTypes('module_rows', 'array[]')
        ;
    }
}

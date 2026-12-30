<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Configure\AdvancedParameters;

use Exception;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Exception\ProfileNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\CannotUpdateSuperAdminPermissionsException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\Exception\PermissionUpdateNotAllowedException;
use PrestaShop\PrestaShop\Core\Domain\Profile\Query\GetProfileForEditing;
use PrestaShop\PrestaShop\Core\Domain\Profile\QueryResult\EditableProfile;
use PrestaShop\PrestaShop\Core\Domain\Tab\Exception\TabNotFoundException;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\ProfilePermissionFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Controller\Attribute\AllShopContext;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows permissions configuration for employee profiles in "Configure > Advanced Parameters > Team > Permissions"
 */
#[AllShopContext]
class PermissionController extends PrestaShopAdminController
{
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))")]
    public function indexAction(
        ProfilePermissionFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.profile_permission')]
        GridFactoryInterface $gridFactory,
    ): Response {
        return $this->render('@PrestaShop/Admin/Configure/AdvancedParameters/Permission/index.html.twig', $this->getMultistoreParameters() + [
            'help_link' => $this->generateSidebarLink('AdminAccess'),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans('Permissions', [], 'Admin.Navigation.Menu'),
            'grid' => $this->presentGrid($gridFactory->getGrid($filters)),
        ]);
    }

    #[DemoRestricted(redirectRoute: 'admin_permissions_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", message: 'You do not have permission to edit this.', redirectRoute: 'admin_permissions_index')]
    public function editAction(
        int $profileId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.profile_permissions_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.profile_permissions_form_handler')]
        FormHandlerInterface $formHandler,
    ): Response {
        try {
            /** @var EditableProfile $profile */
            $profile = $this->dispatchQuery(new GetProfileForEditing($profileId));
            $isSuperAdmin = $profileId === EmployeeContext::SUPER_ADMIN_PROFILE_ID;
            $form = $isSuperAdmin ? null : $formBuilder->getFormFor($profileId);
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

            return $this->redirectToRoute('admin_permissions_index');
        }

        if (null !== $form) {
            try {
                $form->handleRequest($request);
                $handlerResult = $formHandler->handleFor($profileId, $form);

                if ($handlerResult->isSubmitted() && $handlerResult->isValid()) {
                    $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));

                    return $this->redirectToRoute('admin_permissions_index');
                }
            } catch (Exception $e) {
                $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
            }
        }

        return $this->render('@PrestaShop/Admin/Configure/AdvancedParameters/Permission/edit.html.twig', $this->getMultistoreParameters() + [
            'help_link' => $this->generateSidebarLink('AdminAccess'),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans(
                'Editing permissions of the %role_name% role',
                ['%role_name%' => $profile->getLocalizedNames()[$this->getLanguageContext()->getId()] ?? ''],
                'Admin.Navigation.Menu'
            ),
            'permissionsForm' => $form?->createView(),
        ]);
    }

    /**
     * The AllShopContext attribute switches the context, the page only informs about it.
     */
    private function getMultistoreParameters(): array
    {
        return [
            'multistoreInfoTip' => $this->trans(
                'Note that this page is available in all shops context only, this is why your context has just switched.',
                [],
                'Admin.Notifications.Info'
            ),
            'multistoreIsUsed' => $this->getShopContext()->isMultiShopUsed(),
        ];
    }

    private function getErrorMessages(): array
    {
        $invalidDataMessage = $this->trans('The submitted permissions are invalid.', [], 'Admin.Advparameters.Notification');

        return [
            CannotUpdateSuperAdminPermissionsException::class => $this->trans('Administrator permissions cannot be modified.', [], 'Admin.Advparameters.Notification'),
            ModuleNotFoundException::class => $this->trans('A module of the list does not exist anymore. Refresh the page and try again.', [], 'Admin.Advparameters.Notification'),
            PermissionUpdateNotAllowedException::class => [
                PermissionUpdateNotAllowedException::MISSING_UPDATE_RIGHT => $this->trans('You do not have permission to edit this.', [], 'Admin.Notifications.Error'),
                PermissionUpdateNotAllowedException::PERMISSION_NOT_OWNED => $this->trans('You cannot change permissions that you do not have yourself.', [], 'Admin.Advparameters.Notification'),
            ],
            ProfileConstraintException::class => [
                ProfileConstraintException::DUPLICATED_MODULE_PERMISSION => $invalidDataMessage,
                ProfileConstraintException::DUPLICATED_TAB_PERMISSION => $invalidDataMessage,
                ProfileConstraintException::INVALID_MODULE_PERMISSION => $invalidDataMessage,
                ProfileConstraintException::INVALID_TAB_PERMISSION => $invalidDataMessage,
            ],
            ProfileNotFoundException::class => $this->trans('The object cannot be loaded (or found).', [], 'Admin.Notifications.Error'),
            TabNotFoundException::class => $this->trans('A page of the list does not exist anymore. Refresh the page and try again.', [], 'Admin.Advparameters.Notification'),
        ];
    }
}

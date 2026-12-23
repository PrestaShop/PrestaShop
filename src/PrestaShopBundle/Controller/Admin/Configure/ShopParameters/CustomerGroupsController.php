<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Configure\ShopParameters;

use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryException;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\BulkDeleteCustomerGroupsCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\DeleteCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\CustomerGroupSettings;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\BulkCustomerGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotAddGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotUpdateGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetDefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\DefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Feature\FeatureInterface;
use PrestaShop\PrestaShop\Core\Form\FormHandlerInterface as ConfigurationFormHandlerInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\CustomerGroupsFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Controller\BulkActionsTrait;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Controller responsible for "Configure > Shop Parameters > Customer Settings > Groups" page.
 */
class CustomerGroupsController extends PrestaShopAdminController
{
    use BulkActionsTrait;

    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", message: 'Access denied.')]
    public function indexAction(
        Request $request,
        CustomerGroupsFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.customer_groups')]
        GridFactoryInterface $customerGroupsGridFactory,
        #[Autowire(service: 'prestashop.adapter.feature.group_feature')]
        FeatureInterface $groupFeature,
        #[Autowire(service: 'prestashop.admin.customer_groups.default_groups.form_handler')]
        ConfigurationFormHandlerInterface $defaultGroupsFormHandler,
    ): Response {
        $templateParameters = [
            'layoutTitle' => $this->trans('Groups', [], 'Admin.Navigation.Menu'),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'showDisabledFeatureWarning' => !$groupFeature->isActive(),
        ];

        if ($groupFeature->isActive()) {
            $templateParameters['customerGroupsGrid'] = $this->presentGrid($customerGroupsGridFactory->getGrid($filters));
            $templateParameters['defaultGroupNames'] = $this->getDefaultGroupNames();
            $templateParameters['defaultGroupsForm'] = $defaultGroupsFormHandler->getForm()->createView();
            $templateParameters['layoutHeaderToolbarBtn'] = [
                'add' => [
                    'href' => $this->generateUrl('admin_customer_groups_create'),
                    'desc' => $this->trans('Add new group', [], 'Admin.Shopparameters.Feature'),
                    'icon' => 'add_circle_outline',
                ],
            ];
        }

        return $this->render('@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/index.html.twig', $templateParameters);
    }

    #[DemoRestricted(redirectRoute: 'admin_customer_groups_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index')]
    public function saveDefaultGroupsAction(
        Request $request,
        #[Autowire(service: 'prestashop.admin.customer_groups.default_groups.form_handler')]
        ConfigurationFormHandlerInterface $defaultGroupsFormHandler,
    ): RedirectResponse {
        $defaultGroupsForm = $defaultGroupsFormHandler->getForm();
        $defaultGroupsForm->handleRequest($request);

        if ($defaultGroupsForm->isSubmitted()) {
            if (!$defaultGroupsForm->isValid()) {
                $this->addFlashFormErrors($defaultGroupsForm, true);

                return $this->redirectToRoute('admin_customer_groups_index');
            }

            $errors = $defaultGroupsFormHandler->save($defaultGroupsForm->getData());

            if (empty($errors)) {
                $this->addFlash('success', $this->trans('Update successful', [], 'Admin.Notifications.Success'));
            } else {
                $this->addFlashErrors($errors);
            }
        }

        return $this->redirectToRoute('admin_customer_groups_index');
    }

    #[AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index', message: 'You need permission to create this.')]
    public function createAction(
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.customer_group_form_builder')]
        FormBuilderInterface $customerGroupFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.customer_group_form_handler')]
        FormHandlerInterface $customerGroupFormHandler,
        #[Autowire(service: 'prestashop.adapter.feature.group_feature')]
        FeatureInterface $groupFeature,
    ): Response {
        $templateParameters = [
            'layoutTitle' => $this->trans('New group', [], 'Admin.Navigation.Menu'),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'showDisabledFeatureWarning' => !$groupFeature->isActive(),
        ];

        // Like the legacy page, nothing can be saved while the customer groups feature is disabled
        if (!$groupFeature->isActive()) {
            return $this->render('@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/create.html.twig', $templateParameters);
        }

        $customerGroupForm = $customerGroupFormBuilder->getForm();
        $customerGroupForm->handleRequest($request);

        try {
            $handlerResult = $customerGroupFormHandler->handle($customerGroupForm);

            if (null !== $handlerResult->getIdentifiableObjectId()) {
                $this->addFlash('success', $this->trans('Successful creation', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_customer_groups_edit', ['groupId' => $handlerResult->getIdentifiableObjectId()]);
            }
        } catch (GroupException|ShopException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->render('@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/create.html.twig', $templateParameters + [
            'customerGroupForm' => $customerGroupForm->createView(),
        ]);
    }

    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index', message: 'You need permission to edit this.')]
    public function editAction(
        int $groupId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.customer_group_form_builder')]
        FormBuilderInterface $customerGroupFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.customer_group_form_handler')]
        FormHandlerInterface $customerGroupFormHandler,
        #[Autowire(service: 'prestashop.adapter.feature.group_feature')]
        FeatureInterface $groupFeature,
    ): Response {
        try {
            $customerGroupForm = $customerGroupFormBuilder->getFormFor($groupId, [], ['is_edition' => true]);
        } catch (GroupException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

            return $this->redirectToRoute('admin_customer_groups_index');
        }

        $names = $customerGroupForm->get('name')->getData();
        $templateParameters = [
            'layoutTitle' => $this->trans(
                'Editing %name%',
                ['%name%' => $names[$this->getLanguageContext()->getId()] ?? (string) reset($names)],
                'Admin.Navigation.Menu'
            ),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'showDisabledFeatureWarning' => !$groupFeature->isActive(),
        ];

        // Like the legacy page, nothing can be saved while the customer groups feature is disabled
        if (!$groupFeature->isActive()) {
            return $this->render('@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/edit.html.twig', $templateParameters);
        }

        $customerGroupForm->handleRequest($request);

        try {
            $handlerResult = $customerGroupFormHandler->handleFor($groupId, $customerGroupForm);

            if ($handlerResult->isSubmitted() && $handlerResult->isValid()) {
                $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_customer_groups_edit', ['groupId' => $groupId]);
            }
        } catch (GroupException|CategoryException|ModuleNotFoundException|ShopException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->render('@PrestaShop/Admin/Configure/ShopParameters/CustomerSettings/Groups/edit.html.twig', $templateParameters + [
            'customerGroupForm' => $customerGroupForm->createView(),
        ]);
    }

    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index')]
    public function viewAction(int $groupId, LegacyContext $legacyContext): Response
    {
        return $this->redirect($legacyContext->getAdminLink('AdminGroups', true, ['viewgroup' => '', 'id_group' => $groupId]));
    }

    #[DemoRestricted(redirectRoute: 'admin_customer_groups_index')]
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index', message: 'You need permission to delete this.')]
    public function deleteAction(int $groupId): RedirectResponse
    {
        try {
            $this->dispatchCommand(new DeleteCustomerGroupCommand($groupId));
            $this->addFlash('success', $this->trans('Successful deletion', [], 'Admin.Notifications.Success'));
        } catch (GroupException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->redirectToRoute('admin_customer_groups_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_customer_groups_index')]
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_customer_groups_index', message: 'You need permission to delete this.')]
    public function bulkDeleteAction(Request $request): RedirectResponse
    {
        $customerGroupIds = $this->getBulkActionIds($request, 'customer_groups_title_bulk');
        if (empty($customerGroupIds)) {
            $this->addFlash('info', $this->trans('You must select at least one element to delete.', [], 'Admin.Notifications.Error'));

            return $this->redirectToRoute('admin_customer_groups_index');
        }

        try {
            $this->dispatchCommand(new BulkDeleteCustomerGroupsCommand($customerGroupIds));
            $this->addFlash('success', $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success'));
        } catch (BulkCustomerGroupException $e) {
            $errorMessages = $this->getErrorMessages();
            $this->addFlashErrors(array_unique(array_map(
                fn (Throwable $exception): string => $this->getErrorMessageForException($exception, $errorMessages),
                $e->getExceptions()
            )));
        } catch (GroupException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->redirectToRoute('admin_customer_groups_index');
    }

    /**
     * @return array{visitors: string, guests: string, customers: string}
     */
    private function getDefaultGroupNames(): array
    {
        /** @var DefaultCustomerGroups $defaultGroups */
        $defaultGroups = $this->dispatchQuery(new GetDefaultCustomerGroups(
            $this->getShopContext()->getShopConstraint(),
            $this->getLanguageContext()->getId()
        ));

        return [
            'visitors' => $defaultGroups->getVisitorsGroupName(),
            'guests' => $defaultGroups->getGuestsGroupName(),
            'customers' => $defaultGroups->getCustomersGroupName(),
        ];
    }

    private function getErrorMessages(): array
    {
        return [
            BulkCustomerGroupException::class => [
                BulkCustomerGroupException::FAILED_BULK_DELETE => $this->trans(
                    'An error occurred while deleting this selection.',
                    [],
                    'Admin.Notifications.Error'
                ),
            ],
            CannotDeleteGroupException::class => [
                CannotDeleteGroupException::GROUP_USED_AS_DEFAULT => $this->trans(
                    'You cannot delete a group that is used as the visitors, guests or customers default group.',
                    [],
                    'Admin.Shopparameters.Notification'
                ),
                0 => $this->trans('An error occurred while deleting the object.', [], 'Admin.Notifications.Error'),
            ],
            CannotAddGroupException::class => $this->trans('An error occurred while creating an object.', [], 'Admin.Notifications.Error'),
            CannotUpdateGroupException::class => $this->trans('An error occurred while updating an object.', [], 'Admin.Notifications.Error'),
            CategoryException::class => $this->trans('Wrong category ID.', [], 'Admin.Shopparameters.Notification'),
            CategoryNotFoundException::class => $this->trans('Wrong category ID.', [], 'Admin.Shopparameters.Notification'),
            GroupConstraintException::class => [
                GroupConstraintException::INVALID_ID => $this->trans(
                    'The object cannot be loaded (the identifier is missing or invalid)',
                    [],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::INVALID_REDUCTION => $this->trans(
                    'The discount value is incorrect (must be a percentage).',
                    [],
                    'Admin.Shopparameters.Notification'
                ),
                GroupConstraintException::INVALID_CATEGORY_REDUCTION => $this->trans(
                    'The discount value is incorrect (must be a percentage).',
                    [],
                    'Admin.Shopparameters.Notification'
                ),
                GroupConstraintException::DUPLICATE_CATEGORY_REDUCTION => $this->trans(
                    'This category already exists for this group.',
                    [],
                    'Admin.Shopparameters.Feature'
                ),
                GroupConstraintException::EMPTY_SHOP_LIST => $this->trans(
                    'The %s field is required.',
                    [sprintf('"%s"', $this->trans('Store association', [], 'Admin.Global'))],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::EMPTY_NAME => $this->trans(
                    'The field %field_name% is required at least in your default language.',
                    ['%field_name%' => $this->trans('Name', [], 'Admin.Global')],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::NAME_TOO_LONG => $this->trans(
                    'The %1$s field is too long (%2$d chars max).',
                    ['%1$s' => $this->trans('Name', [], 'Admin.Global'), '%2$d' => CustomerGroupSettings::MAX_NAME_LENGTH],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::INVALID_NAME => $this->trans(
                    'The %s field is invalid.',
                    [sprintf('"%s"', $this->trans('Name', [], 'Admin.Global'))],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::INVALID_PRICE_DISPLAY_METHOD => $this->trans(
                    'The %s field is invalid.',
                    [sprintf('"%s"', $this->trans('Price display method', [], 'Admin.Shopparameters.Feature'))],
                    'Admin.Notifications.Error'
                ),
                GroupConstraintException::MODULES_SHOP_NOT_ASSOCIATED => $this->trans(
                    'This group is not associated with the current store, so its modules cannot be changed here. Every module is authorized on the stores you add to it.',
                    [],
                    'Admin.Shopparameters.Help'
                ),
                GroupConstraintException::DEFAULT_GROUP_SHOP_REMOVED => $this->trans(
                    'This group is a default group of a store you are removing. Choose another default group for this store first.',
                    [],
                    'Admin.Shopparameters.Notification'
                ),
                GroupConstraintException::UNAUTHORIZED_SHOP => $this->trans('You do not have permission to edit this.', [], 'Admin.Notifications.Error'),
            ],
            GroupException::class => $this->trans('An unexpected error occurred.', [], 'Admin.Notifications.Error'),
            GroupNotFoundException::class => $this->trans(
                'The object cannot be loaded (or found).',
                [],
                'Admin.Notifications.Error'
            ),
            ModuleNotFoundException::class => $this->trans('The object cannot be loaded (or found).', [], 'Admin.Notifications.Error'),
            ShopException::class => $this->trans('An unexpected error occurred.', [], 'Admin.Notifications.Error'),
            ShopNotFoundException::class => $this->trans('The object cannot be loaded (or found).', [], 'Admin.Notifications.Error'),
        ];
    }
}

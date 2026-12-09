<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Sell\BusinessEntity;

use Exception;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\BulkDeleteBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\DeleteBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command\EditBusinessEntityCommand;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BulkDeleteBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityAddressNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityBillingAddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessIdentifierNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotAddBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotDeleteBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\CannotUpdateBusinessEntityException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\UnableToCreateBusinessEntityAddress;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetBusinessEntityForEditing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetBusinessEntityForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetDuplicateBusinessIdentifiers;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Query\GetPendingBusinessEntitiesCount;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\BusinessEntityForViewing;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\DuplicateBusinessIdentifier;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\QueryResult\EditableBusinessEntity;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\BusinessEntityGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\GridDefinitionFactoryInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\BusinessEntityFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Entity\Enum\BusinessEntityStatus;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\BusinessEntityType;
use PrestaShopBundle\Form\Admin\Sell\BusinessEntity\EditBusinessEntityStatusType;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class BusinessEntitiesController manages the "Sell > Business Entities" page.
 */
class BusinessEntitiesController extends PrestaShopAdminController
{
    /**
     * Lists the business entities the employee is allowed to see, scoped to the current shop context.
     */
    #[AdminSecurity("is_granted('read', 'AdminBusinessEntities')")]
    public function listAction(
        BusinessEntityFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.business_entity')]
        GridFactoryInterface $businessEntityGridFactory,
    ): Response {
        $pendingCount = $this->dispatchQuery(new GetPendingBusinessEntitiesCount());

        $currentStatusFilter = $filters->getFilters()['status'] ?? null;
        $isPendingFilter = ($currentStatusFilter === BusinessEntityStatus::PENDING->value);

        $pendingUrl = $this->generateUrl('admin_business_entities_list', [
            BusinessEntityGridDefinitionFactory::GRID_ID => [
                'filters' => ['status' => BusinessEntityStatus::PENDING->value],
            ],
        ]);

        return $this->render(
            '@PrestaShop/Admin/Sell/BusinessEntity/list.html.twig',
            [
                'enableSidebar' => true,
                'help_link' => $this->generateSidebarLink('AdminBusinessEntities'),
                'layoutTitle' => $this->trans('Business entities', [], 'Admin.Navigation.Menu'),
                'layoutHeaderToolbarBtn' => $this->getBusinessEntitiesToolbarButtons(),
                'businessEntityGrid' => $this->presentGrid($businessEntityGridFactory->getGrid($filters)),
                'pendingCount' => $pendingCount,
                'pendingUrl' => $pendingUrl,
                'isPendingFilter' => $isPendingFilter,
            ]
        );
    }

    /**
     * Applies the filters submitted from the listing and redirects back to it.
     */
    #[AdminSecurity("is_granted('read', 'AdminBusinessEntities')")]
    public function searchAction(
        Request $request,
        #[Autowire(service: BusinessEntityGridDefinitionFactory::class)]
        GridDefinitionFactoryInterface $businessEntityGridDefinitionFactory,
    ): RedirectResponse {
        return $this->buildSearchResponse(
            $businessEntityGridDefinitionFactory,
            $request,
            BusinessEntityGridDefinitionFactory::GRID_ID,
            'admin_business_entities_list'
        );
    }

    /**
     * Shows a single business entity in read-only. An entity belonging to another shop is reported
     * as not found rather than as an access error, so the listing does not leak its existence.
     */
    #[AdminSecurity("is_granted('read', 'AdminBusinessEntities')", redirectRoute: 'admin_business_entities_list')]
    public function viewAction(
        int $businessEntityId,
    ): Response {
        try {
            /** @var BusinessEntityForViewing $businessEntityForViewing */
            $businessEntityForViewing = $this->dispatchQuery(
                new GetBusinessEntityForViewing($businessEntityId)
            );
        } catch (BusinessEntityException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

            return $this->redirectToRoute('admin_business_entities_list');
        }

        return $this->render(
            '@PrestaShop/Admin/Sell/BusinessEntity/view.html.twig',
            [
                'enableSidebar' => true,
                'help_link' => $this->generateSidebarLink('AdminBusinessEntities'),
                'layoutTitle' => $this->trans(
                    'Business entity %name%',
                    [
                        '%name%' => $businessEntityForViewing->getName(),
                    ],
                    'Admin.Navigation.Menu'
                ),
                'layoutHeaderToolbarBtn' => $this->getBusinessEntityViewToolbarButtons($businessEntityId),
                'businessEntity' => $businessEntityForViewing,
            ]
        );
    }

    #[AdminSecurity("is_granted('create', 'AdminBusinessEntities')", message: 'You do not have permission to create this.', redirectRoute: 'admin_business_entities_list')]
    public function createAction(
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.business_entity_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.business_entity_form_handler')]
        FormHandlerInterface $formHandler,
    ): Response {
        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        try {
            $result = $formHandler->handle($form);
            if (null !== $result->getIdentifiableObjectId()) {
                $this->addFlash(
                    'success',
                    $this->trans('Business entity successfully created.', [], 'Admin.Notifications.Success')
                );

                return $this->redirectToRoute('admin_business_entities_list');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->render(
            '@PrestaShop/Admin/Sell/BusinessEntity/create.html.twig',
            [
                'layoutTitle' => $this->trans('New business entity', [], 'Admin.Navigation.Menu'),
                'businessEntityForm' => $form->createView(),
                'enableSidebar' => true,
                'help_link' => $this->generateSidebarLink('AdminBusinessEntities'),
            ]
        );
    }

    #[AdminSecurity("is_granted('update', 'AdminBusinessEntities')", message: 'You do not have permission to edit this.', redirectRoute: 'admin_business_entities_list')]
    public function editAction(
        int $businessEntityId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.business_entity_form_builder')]
        FormBuilderInterface $formBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.business_entity_form_handler')]
        FormHandlerInterface $formHandler,
    ): Response {
        try {
            /** @var BusinessEntityForViewing $businessEntityForViewing */
            $businessEntityForViewing = $this->dispatchQuery(new GetBusinessEntityForViewing($businessEntityId));
            $form = $formBuilder->getFormFor($businessEntityId, [], [
                BusinessEntityType::OPTION_BILLING_ADDRESS_REQUIRED => false,
                BusinessEntityType::OPTION_DELIVERY_ADDRESSES => $businessEntityForViewing->getDeliveryAddresses(),
                BusinessEntityType::OPTION_INVOICE_ADDRESSES => $businessEntityForViewing->getInvoiceAddresses(),
            ]);
        } catch (BusinessEntityException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

            return $this->redirectToRoute('admin_business_entities_list');
        }

        $form->handleRequest($request);

        try {
            $result = $formHandler->handleFor($businessEntityId, $form);

            if (null !== $result->getIdentifiableObjectId()) {
                $this->addFlash('success', $this->trans('Successful update.', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_business_entities_view', ['businessEntityId' => $businessEntityId]);
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

            if ($e instanceof BusinessEntityNotFoundException) {
                return $this->redirectToRoute('admin_business_entities_list');
            }

            if ($e instanceof BusinessEntityAddressNotFoundException
                || $e instanceof BusinessIdentifierNotFoundException
                || $e instanceof CannotUpdateBusinessEntityException
            ) {
                return $this->redirectToRoute('admin_business_entities_edit', ['businessEntityId' => $businessEntityId]);
            }
        }

        return $this->render(
            '@PrestaShop/Admin/Sell/BusinessEntity/edit.html.twig',
            [
                'layoutTitle' => $businessEntityForViewing->getName(),
                'businessEntityForm' => $form->createView(),
                'businessEntity' => $businessEntityForViewing,
                'businessEntityId' => $businessEntityId,
                'enableSidebar' => true,
                'help_link' => $this->generateSidebarLink('AdminBusinessEntities'),
            ]
        );
    }

    #[DemoRestricted(redirectRoute: 'admin_business_entities_list')]
    #[AdminSecurity("is_granted('update', 'AdminBusinessEntities')", message: 'You do not have permission to edit this.', redirectRoute: 'admin_business_entities_list')]
    public function statusAction(int $businessEntityId, Request $request): Response
    {
        $isLiteDisplaying = $request->query->has('liteDisplaying');

        try {
            /** @var EditableBusinessEntity $businessEntity */
            $businessEntity = $this->dispatchQuery(new GetBusinessEntityForEditing($businessEntityId));
        } catch (BusinessEntityException $e) {
            if (!$isLiteDisplaying) {
                $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));

                return $this->redirectToRoute('admin_business_entities_list');
            }

            return $this->render(
                '@PrestaShop/Admin/Sell/BusinessEntity/status_not_found.html.twig',
                ['errorMessage' => $this->getErrorMessageForException($e, $this->getErrorMessages())],
                new Response('', Response::HTTP_NOT_FOUND)
            );
        }

        $form = $this->createForm(EditBusinessEntityStatusType::class, [
            EditBusinessEntityStatusType::FIELD_STATUS => $businessEntity->getStatus(),
        ]);
        $form->handleRequest($request);

        $errorMessage = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $command = new EditBusinessEntityCommand($businessEntityId);
                $command->setStatus($form->getData()[EditBusinessEntityStatusType::FIELD_STATUS]);

                $this->dispatchCommand($command);

                $this->addFlash('success', $this->trans('Successful update.', [], 'Admin.Notifications.Success'));

                if ($isLiteDisplaying) {
                    return $this->redirectToRoute('admin_business_entities_status', [
                        'businessEntityId' => $businessEntityId,
                        'liteDisplaying' => 1,
                        'statusUpdated' => 1,
                    ]);
                }

                return $this->redirectToRoute('admin_business_entities_list');
            } catch (Exception $e) {
                $errorMessage = $this->getErrorMessageForException($e, $this->getErrorMessages());
            }
        }

        return $this->render(
            '@PrestaShop/Admin/Sell/BusinessEntity/status.html.twig',
            [
                'businessEntityId' => $businessEntityId,
                'businessEntityName' => $businessEntity->getName(),
                'editStatusForm' => $form->createView(),
                'enableSidebar' => true,
                'errorMessage' => $errorMessage,
                'help_link' => $this->generateSidebarLink('AdminBusinessEntities'),
                'layoutTitle' => $this->trans('Edit status', [], 'Admin.Orderscustomers.Feature'),
                'lightDisplay' => $isLiteDisplaying,
                'statusUpdated' => $isLiteDisplaying && $request->query->has('statusUpdated'),
            ]
        );
    }

    #[DemoRestricted(redirectRoute: 'admin_business_entities_list')]
    #[AdminSecurity("is_granted('delete', 'AdminBusinessEntities')", message: 'You do not have permission to delete this.', redirectRoute: 'admin_business_entities_list')]
    public function deleteAction(int $businessEntityId): RedirectResponse
    {
        try {
            $this->dispatchCommand(new DeleteBusinessEntityCommand($businessEntityId));
            $this->addFlash(
                'success',
                $this->trans('Successful deletion.', [], 'Admin.Notifications.Success')
            );
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->redirectToRoute('admin_business_entities_list');
    }

    #[DemoRestricted(redirectRoute: 'admin_business_entities_list')]
    #[AdminSecurity("is_granted('delete', 'AdminBusinessEntities')", message: 'You do not have permission to delete this.', redirectRoute: 'admin_business_entities_list')]
    public function bulkDeleteAction(Request $request): RedirectResponse
    {
        $businessEntityIds = array_map(
            'intval',
            $request->request->all(BusinessEntityGridDefinitionFactory::GRID_ID . '_business_entities_bulk')
        );

        if (empty($businessEntityIds)) {
            $this->addFlash(
                'error',
                $this->trans('You must select at least one element to delete.', [], 'Admin.Notifications.Error')
            );

            return $this->redirectToRoute('admin_business_entities_list');
        }

        try {
            $this->dispatchCommand(new BulkDeleteBusinessEntityCommand($businessEntityIds));
            $this->addFlash(
                'success',
                $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success')
            );
        } catch (BulkDeleteBusinessEntityException $e) {
            $skippedCount = count($e->getExceptions());
            $deletedCount = count($businessEntityIds) - $skippedCount;

            if ($deletedCount > 0) {
                $this->addFlash(
                    'success',
                    $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success')
                );
            }

            $this->addFlash(
                'warning',
                $this->trans(
                    '%count% of the selected business entities could not be deleted.',
                    ['%count%' => $skippedCount],
                    'Admin.Orderscustomers.Notification'
                )
            );
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages()));
        }

        return $this->redirectToRoute('admin_business_entities_list');
    }

    #[AdminSecurity("is_granted('read', 'AdminBusinessEntities')")]
    public function checkDuplicateIdentifiersAction(Request $request): JsonResponse
    {
        $identifiers = $this->getSubmittedIdentifiers($request);

        if (!count($identifiers)) {
            return $this->json(['duplicates' => []]);
        }

        $countryId = $request->request->getInt('countryId');
        $businessEntityId = $request->request->getInt('businessEntityId');

        try {
            $query = new GetDuplicateBusinessIdentifiers(
                $identifiers,
                $this->getShopContext()->getShopConstraint(),
                $countryId > 0 ? $countryId : null,
                $businessEntityId > 0 ? $businessEntityId : null
            );
        } catch (BusinessEntityIdentifierConstraintException) {
            return $this->json(['duplicates' => []]);
        }

        /** @var array<DuplicateBusinessIdentifier> $duplicates */
        $duplicates = $this->dispatchQuery($query);

        return $this->json([
            'duplicates' => array_map(
                static fn (DuplicateBusinessIdentifier $duplicate): array => [
                    'label' => $duplicate->getBusinessIdentifierLabel(),
                    'value' => $duplicate->getValue(),
                    'businessEntityName' => $duplicate->getBusinessEntityName(),
                ],
                $duplicates
            ),
        ]);
    }

    /**
     * @return array<array{businessIdentifierId: int, value: string}>
     */
    private function getSubmittedIdentifiers(Request $request): array
    {
        $identifiers = [];
        foreach ($request->request->all('identifiers') as $submittedIdentifier) {
            $businessIdentifierId = $submittedIdentifier['businessIdentifierId'] ?? null;
            $value = $submittedIdentifier['value'] ?? null;

            if (!is_scalar($businessIdentifierId) || !is_scalar($value)) {
                continue;
            }

            $identifiers[] = ['businessIdentifierId' => (int) $businessIdentifierId, 'value' => trim((string) $value)];
        }

        return $identifiers;
    }

    private function getBusinessEntitiesToolbarButtons(): array
    {
        $toolbarButtons = [];

        $toolbarButtons['add'] = [
            'href' => $this->generateUrl('admin_business_entities_create'),
            'desc' => $this->trans('Add new business entity', [], 'Admin.Navigation.Menu'),
            'icon' => 'add_circle_outline',
        ];

        return $toolbarButtons;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function getBusinessEntityViewToolbarButtons(int $businessEntityId): array
    {
        $toolbarButtons = [];

        $toolbarButtons['edit'] = [
            'href' => $this->generateUrl('admin_business_entities_edit', ['businessEntityId' => $businessEntityId]),
            'desc' => $this->trans('Edit business entity', [], 'Admin.Orderscustomers.Feature'),
            'icon' => 'mode_edit',
        ];

        return $toolbarButtons;
    }

    private function getErrorMessages(): array
    {
        return [
            BusinessEntityNotFoundException::class => $this->trans(
                'The object cannot be loaded (or found).',
                [],
                'Admin.Notifications.Error'
            ),
            BusinessEntityConstraintException::class => [
                BusinessEntityConstraintException::INVALID_ID => $this->trans(
                    'The object cannot be loaded (the identifier is missing or invalid)',
                    [],
                    'Admin.Notifications.Error'
                ),
            ],
            CannotAddBusinessEntityException::class => $this->trans(
                'An error occurred while creating the business entity.',
                [],
                'Admin.Notifications.Error'
            ),
            UnableToCreateBusinessEntityAddress::class => $this->trans(
                'An error occurred while creating the address.',
                [],
                'Admin.Notifications.Error'
            ),
            CannotUpdateBusinessEntityException::class => $this->trans(
                'An error occurred while updating the business entity.',
                [],
                'Admin.Notifications.Error'
            ),
            CannotDeleteBusinessEntityException::class => $this->trans(
                'An error occurred while deleting the business entity.',
                [],
                'Admin.Notifications.Error'
            ),
            BusinessEntityBillingAddressConstraintException::class => [
                BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS => $this->trans(
                    'At least one billing address is required.',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MISSING_BILLING_ADDRESS_USED_AS_SHIPPING => $this->trans(
                    'At least one billing address is required if you want to use default billing address as shipping address.',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MISSING_SHIPPING_ADDRESS => $this->trans(
                    'At least one shipping address is required if you don\'t want to use default billing address as shipping address.',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_BILLING_ADDRESS => $this->trans(
                    'You must have one default billing address',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MISSING_DEFAULT_SHIPPING_ADDRESS => $this->trans(
                    'You must have one default shipping address',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_BILLING_ADDRESSES => $this->trans(
                    'You must have only one default billing address',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityBillingAddressConstraintException::MULTIPLE_DEFAULT_SHIPPING_ADDRESSES => $this->trans(
                    'You must have only one default shipping address',
                    [],
                    'Admin.Notifications.Error'
                ),
            ],
            BusinessEntityIdentifierConstraintException::class => [
                BusinessEntityIdentifierConstraintException::DUPLICATE_IDENTIFIER_TYPE => $this->trans(
                    'A business ID cannot be added twice.',
                    [],
                    'Admin.Notifications.Error'
                ),
                BusinessEntityIdentifierConstraintException::MISSING_IDENTIFIER => $this->trans(
                    'You must add at least one business ID.',
                    [],
                    'Admin.Notifications.Error'
                ),
            ],
            BusinessIdentifierNotFoundException::class => $this->trans(
                'The selected business ID could not be found.',
                [],
                'Admin.Notifications.Error'
            ),
            BusinessEntityAddressNotFoundException::class => $this->trans(
                'The selected address is not linked to this business entity.',
                [],
                'Admin.Orderscustomers.Notification'
            ),
        ];
    }
}

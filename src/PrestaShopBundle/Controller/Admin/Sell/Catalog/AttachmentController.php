<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShopBundle\Controller\Admin\Sell\Catalog;

use Exception;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Command\BulkDeleteAttachmentsCommand;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Command\DeleteAttachmentCommand;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Command\RemoveProductsFromAttachmentCommand;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\AttachmentConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\AttachmentNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\AttachmentUploadFailedException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\BulkDeleteAttachmentsException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\CannotAddAttachmentException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\CannotUnlinkAttachmentException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\CannotUpdateAttachmentException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\DeleteAttachmentException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\EmptyFileException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\EmptySearchException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Exception\EmptySearchInputException;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Query\GetAttachment;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Query\GetAttachmentForEditing;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Query\GetAttachmentInformation;
use PrestaShop\PrestaShop\Core\Domain\Attachment\Query\SearchAttachment;
use PrestaShop\PrestaShop\Core\Domain\Attachment\QueryResult\Attachment;
use PrestaShop\PrestaShop\Core\Domain\Attachment\QueryResult\AttachmentInformation;
use PrestaShop\PrestaShop\Core\Domain\Attachment\QueryResult\EditableAttachment;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AttachmentProductGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\AttachmentFilters;
use PrestaShop\PrestaShop\Core\Search\Filters\AttachmentProductFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class is responsible for "Sell > Catalog > Files" page.
 */
class AttachmentController extends PrestaShopAdminController
{
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))")]
    public function indexAction(
        Request $request,
        AttachmentFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.attachment')]
        GridFactoryInterface $attachmentGridFactory
    ): Response {
        $attachmentGrid = $attachmentGridFactory->getGrid($filters);

        return $this->render('@PrestaShop/Admin/Sell/Catalog/Attachment/index.html.twig', [
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'attachmentGrid' => $this->presentGrid($attachmentGrid),
            'enableSidebar' => true,
            'layoutHeaderToolbarBtn' => $this->getAttachmentToolbarButtons(),
        ]);
    }

    /**
     * Show "Add new" form and handle form submit.
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index', message: 'You do not have permission to create this.')]
    public function createAction(
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.attachment_form_builder')]
        FormBuilderInterface $attachmentFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.attachment_form_handler')]
        FormHandlerInterface $attachmentFormHandler
    ): Response {
        $attachmentForm = $attachmentFormBuilder->getForm();
        $attachmentForm->handleRequest($request);

        try {
            $handlerResult = $attachmentFormHandler->handle($attachmentForm);

            if ($handlerResult->isSubmitted() && $handlerResult->isValid()) {
                $this->addFlash('success', $this->trans('Successful creation', [], 'Admin.Notifications.Success'));

                if ($request->get('saveAndStay') !== null) {
                    // Keep the initial query parameters (to keep liteDisplay or saveAndStay for example)
                    $parameters = array_merge([
                        'attachmentId' => $handlerResult->getIdentifiableObjectId(),
                    ], $request->query->all());

                    return $this->redirectToRoute('admin_attachments_edit', $parameters);
                }

                return $this->redirectToRoute('admin_attachments_index');
            }
        } catch (Exception $e) {
            $message = $this->getErrorMessageForException($e, $this->getErrorMessages($e));
            $this->addFlash('error', $message);
        }

        return $this->render('@PrestaShop/Admin/Sell/Catalog/Attachment/add.html.twig', [
            'lightDisplay' => $request->query->has('liteDisplaying'),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans('New file', [], 'Admin.Navigation.Menu'),
            'attachmentForm' => $attachmentForm->createView(),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
        ]);
    }

    /**
     * Show & process attachment editing.
     *
     * @param int $attachmentId
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index', message: 'You do not have permission to edit this.')]
    public function editAction(
        int $attachmentId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.attachment_form_builder')]
        FormBuilderInterface $attachmentFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.attachment_form_handler')]
        FormHandlerInterface $attachmentFormHandler
    ): Response {
        try {
            /** @var EditableAttachment $attachmentInformation */
            $attachmentInformation = $this->dispatchQuery(new GetAttachmentForEditing((int) $attachmentId));

            $attachmentForm = $attachmentFormBuilder->getFormFor((int) $attachmentId);

            $attachmentForm->handleRequest($request);
            $result = $attachmentFormHandler->handleFor((int) $attachmentId, $attachmentForm);

            if ($result->isSubmitted() && $result->isValid()) {
                $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_attachments_index');
            }
        } catch (CannotUnlinkAttachmentException $e) {
            $this->addFlash('warning', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));

            return $this->redirectToRoute('admin_attachments_index');
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));

            if ($e instanceof AttachmentNotFoundException) {
                return $this->redirectToRoute('admin_attachments_index');
            }
        }

        if (!isset($attachmentInformation) || !isset($attachmentForm)) {
            return $this->redirectToRoute('admin_attachments_index');
        }

        $names = $attachmentInformation->getName();

        return $this->render('@PrestaShop/Admin/Sell/Catalog/Attachment/edit.html.twig', [
            'enableSidebar' => true,
            'layoutTitle' => $this->trans(
                'Editing file %value%',
                ['%value%' => reset($names)],
                'Admin.Navigation.Menu'
            ),
            'attachmentForm' => $attachmentForm->createView(),
            'attachmentId' => $attachmentId,
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'layoutHeaderToolbarBtn' => [
                'products' => [
                    'href' => $this->generateUrl('admin_attachments_products', ['attachmentId' => $attachmentId]),
                    'desc' => $this->trans('Products', [], 'Admin.Global'),
                    'icon' => 'list',
                ],
            ],
        ]);
    }

    /**
     * The products a file is attached to, on a page of their own.
     */
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index')]
    public function productsAction(
        int $attachmentId,
        Request $request,
        AttachmentProductFilters $attachmentProductFilters,
        #[Autowire(service: 'prestashop.core.grid.factory.attachment_product')]
        GridFactoryInterface $attachmentProductGridFactory
    ): Response {
        try {
            /** @var EditableAttachment $attachmentInformation */
            $attachmentInformation = $this->dispatchQuery(new GetAttachmentForEditing($attachmentId));
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));

            return $this->redirectToRoute('admin_attachments_index');
        }

        $names = $attachmentInformation->getName();

        return $this->render('@PrestaShop/Admin/Sell/Catalog/Attachment/products.html.twig', [
            'enableSidebar' => true,
            'layoutTitle' => $this->trans(
                'Products of file %value%',
                ['%value%' => reset($names)],
                'Admin.Navigation.Menu'
            ),
            'attachmentProductGrid' => $this->presentGrid($attachmentProductGridFactory->getGrid($attachmentProductFilters)),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'layoutHeaderToolbarBtn' => [
                'edit' => [
                    'href' => $this->generateUrl('admin_attachments_edit', ['attachmentId' => $attachmentId]),
                    'desc' => $this->trans('Edit', [], 'Admin.Actions'),
                    'icon' => 'mode_edit',
                ],
            ],
        ]);
    }

    /**
     * View attachment.
     */
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index', message: 'You do not have permission to edit this.')]
    public function viewAction(int $attachmentId): Response
    {
        try {
            /** @var Attachment $attachment */
            $attachment = $this->dispatchCommand(new GetAttachment((int) $attachmentId));

            return $this->file($attachment->getPath(), $attachment->getName());
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_attachments_index');
    }

    /**
     * Deletes attachment
     */
    #[DemoRestricted(redirectRoute: 'admin_attachments_index')]
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index')]
    public function deleteAction(int $attachmentId): RedirectResponse
    {
        try {
            $this->dispatchCommand(new DeleteAttachmentCommand((int) $attachmentId));
            $this->addFlash(
                'success',
                $this->trans('Successful deletion', [], 'Admin.Notifications.Success')
            );
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_attachments_index');
    }

    /**
     * Delete attachments in bulk action.
     */
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_index', message: 'You do not have permission to delete this.')]
    public function deleteBulkAction(Request $request): RedirectResponse
    {
        $attachmentIds = $this->getBulkAttachmentsFromRequest($request);

        try {
            $this->dispatchCommand(new BulkDeleteAttachmentsCommand($attachmentIds));
            $this->addFlash(
                'success',
                $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success')
            );
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_attachments_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_attachments_products', redirectQueryParamsToKeep: ['attachmentId'])]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_products', redirectQueryParamsToKeep: ['attachmentId'])]
    public function removeProductAction(int $attachmentId, int $productId): RedirectResponse
    {
        return $this->removeProducts($attachmentId, [$productId]);
    }

    #[DemoRestricted(redirectRoute: 'admin_attachments_products', redirectQueryParamsToKeep: ['attachmentId'])]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_attachments_products', redirectQueryParamsToKeep: ['attachmentId'])]
    public function removeProductsBulkAction(Request $request, int $attachmentId): RedirectResponse
    {
        return $this->removeProducts(
            $attachmentId,
            array_map('intval', $request->request->all(AttachmentProductGridDefinitionFactory::GRID_ID . '_bulk'))
        );
    }

    /**
     * @param int $attachmentId
     *
     * @return JsonResponse
     */
    #[AdminSecurity("is_granted('read', 'AdminProducts') || is_granted('read', 'AdminAttachments')")]
    public function getAttachmentInfoAction(int $attachmentId): JsonResponse
    {
        $attachmentInfo = $this->dispatchQuery(new GetAttachmentInformation($attachmentId));

        return $this->json(['attachmentInfo' => $this->presentAttachmentInfo($attachmentInfo)]);
    }

    /**
     * @param string $searchPhrase
     *
     * @return JsonResponse
     */
    #[AdminSecurity("is_granted('read', 'AdminProducts') || is_granted('read', 'AdminAttachments')")]
    public function searchAction(string $searchPhrase): JsonResponse
    {
        try {
            /** @var AttachmentInformation[] $attachments */
            $attachments = $this->dispatchQuery(new SearchAttachment($searchPhrase));
        } catch (EmptySearchException|EmptySearchInputException $e) {
            return $this->json(
                ['message' => $this->getErrorMessageForException($e, $this->getErrorMessages($e))],
                Response::HTTP_NOT_FOUND
            );
        }

        $result = [];
        foreach ($attachments as $attachment) {
            $result[] = $this->presentAttachmentInfo($attachment);
        }

        return $this->json($result);
    }

    /**
     * Same search with the phrase in the query string: in the path, a "/" splits the route and the web server
     * refuses its encoded form. It goes through searchAction so that an override of it still applies.
     */
    #[AdminSecurity("is_granted('read', 'AdminProducts') || is_granted('read', 'AdminAttachments')")]
    public function searchByQueryAction(Request $request): JsonResponse
    {
        return $this->searchAction($request->query->getString('query'));
    }

    /**
     * @param AttachmentInformation $productAttachmentInfo
     *
     * @return array<string, mixed>
     */
    private function presentAttachmentInfo(AttachmentInformation $productAttachmentInfo): array
    {
        $localizedNames = $productAttachmentInfo->getLocalizedNames();

        return [
            'attachment_id' => $productAttachmentInfo->getAttachmentId(),
            'name' => $localizedNames[$this->getLanguageContext()->getId()] ?? reset($localizedNames),
            'file_name' => $productAttachmentInfo->getFilename(),
            'mime_type' => $productAttachmentInfo->getMimeType(),
        ];
    }

    /**
     * @param Exception $e
     */
    private function getErrorMessages(?Exception $e = null): array
    {
        return [
            DeleteAttachmentException::class => $this->trans(
                'An error occurred while deleting the object.',
                [],
                'Admin.Notifications.Error'
            ),
            AttachmentNotFoundException::class => $this->trans(
                'The object cannot be loaded (or found).',
                [],
                'Admin.Notifications.Error'
            ),
            AttachmentConstraintException::class => [
                AttachmentConstraintException::INVALID_ID => $this->trans(
                    'The object cannot be loaded (the identifier is missing or invalid)',
                    [],
                    'Admin.Notifications.Error'
                ),
                AttachmentConstraintException::INVALID_FILE_SIZE => $this->trans(
                    'Upload error. Please check your server configurations for the maximum upload size allowed.',
                    [],
                    'Admin.Catalog.Notification'
                ),
                AttachmentConstraintException::EMPTY_NAME => $this->trans(
                    'An attachment name is required.',
                    [],
                    'Admin.Catalog.Notification'
                ),
                AttachmentConstraintException::EMPTY_DESCRIPTION => $this->trans(
                    'Invalid description for %s language.',
                    [],
                    'Admin.Catalog.Notification'
                ),
                AttachmentConstraintException::INVALID_FIELDS => $this->trans(
                    'An error occurred when attempting to update the required fields.',
                    [],
                    'Admin.Notifications.Error'
                ),
                AttachmentConstraintException::INVALID_DESCRIPTION => $this->trans(
                    'Invalid description for %s language.',
                    [],
                    'Admin.Catalog.Notification'
                ),
                AttachmentConstraintException::MISSING_NAME_IN_DEFAULT_LANGUAGE => $this->trans(
                    'The %s field is not valid',
                    [
                        sprintf('"%s"', $this->trans('Name', [], 'Admin.Global')),
                    ],
                    'Admin.Notifications.Error'
                ),
            ],
            AttachmentUploadFailedException::class => $this->trans(
                'Failed to copy the file.',
                [],
                'Admin.Catalog.Notification'
            ),
            CannotAddAttachmentException::class => $this->trans(
                'This attachment was unable to be loaded into the database.',
                [],
                'Admin.Catalog.Notification'
            ),
            CannotUpdateAttachmentException::class => $this->trans(
                'This attachment was unable to be loaded into the database.',
                [],
                'Admin.Catalog.Notification'
            ),
            BulkDeleteAttachmentsException::class => sprintf(
                '%s: %s',
                $this->trans(
                    'An error occurred while deleting this selection.',
                    [],
                    'Admin.Notifications.Error'
                ),
                $e instanceof BulkDeleteAttachmentsException ? implode(', ', $e->getAttachmentIds()) : ''
            ),
            EmptyFileException::class => $this->trans('No file has been selected', [], 'Admin.Notifications.Error'),
        ];
    }

    /**
     * @param int[] $productIds
     */
    private function removeProducts(int $attachmentId, array $productIds): RedirectResponse
    {
        try {
            $this->dispatchCommand(new RemoveProductsFromAttachmentCommand($attachmentId, $productIds));
            $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_attachments_products', ['attachmentId' => $attachmentId]);
    }

    /**
     * @param Request $request
     *
     * @return array
     */
    private function getBulkAttachmentsFromRequest(Request $request): array
    {
        $attachmentIds = $request->request->all('attachment_files_bulk');

        foreach ($attachmentIds as $i => $attachmentId) {
            $attachmentIds[$i] = (int) $attachmentId;
        }

        return $attachmentIds;
    }

    /**
     * @return array
     */
    private function getAttachmentToolbarButtons(): array
    {
        $toolbarButtons = [];

        $toolbarButtons['add'] = [
            'href' => $this->generateUrl('admin_attachments_create'),
            'desc' => $this->trans('Add new file', [], 'Admin.Catalog.Feature'),
            'icon' => 'add_circle_outline',
        ];

        return $toolbarButtons;
    }
}

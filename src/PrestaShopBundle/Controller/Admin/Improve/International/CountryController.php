<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Improve\International;

use Exception;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\BulkDeleteCountriesCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\BulkToggleCountriesStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\BulkUpdateCountryZoneCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\DeleteCountryCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Command\ToggleCountryStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\BulkCountryException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CannotDeleteCountryException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CannotEditCountryException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CannotToggleCountryStatusException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryValidationException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\DeleteCountryException;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\DuplicateCountryIsoCodeException;
use PrestaShop\PrestaShop\Core\Domain\Country\Query\GetCountryForEditing;
use PrestaShop\PrestaShop\Core\Domain\Country\QueryResult\CountryForEditing;
use PrestaShop\PrestaShop\Core\Domain\Zone\Exception\ZoneException;
use PrestaShop\PrestaShop\Core\Domain\Zone\Exception\ZoneNotFoundException;
use PrestaShop\PrestaShop\Core\Form\FormHandlerInterface as ConfigurationFormHandlerInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Builder\FormBuilderInterface;
use PrestaShop\PrestaShop\Core\Form\IdentifiableObject\Handler\FormHandlerInterface;
use PrestaShop\PrestaShop\Core\Grid\GridFactoryInterface;
use PrestaShop\PrestaShop\Core\Search\Filters\CountryFilters;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Form\Admin\Improve\International\Locations\ChangeCountriesZoneType;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use PrestaShopBundle\Security\Attribute\DemoRestricted;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * CountryController is responsible for handling "Improve > International > Locations > Countries"
 */
class CountryController extends PrestaShopAdminController
{
    /**
     * Show countries listing page
     *
     * @param Request $request
     * @param CountryFilters $filters
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('read', request.get('_legacy_controller'))")]
    public function indexAction(
        Request $request,
        CountryFilters $filters,
        #[Autowire(service: 'prestashop.core.grid.factory.country')]
        GridFactoryInterface $countryGridFactory,
        #[Autowire(service: 'prestashop.admin.country.options.form_handler')]
        ConfigurationFormHandlerInterface $countryOptionsFormHandler
    ): Response {
        $countryGrid = $countryGridFactory->getGrid($filters);
        $countryOptionsForm = $countryOptionsFormHandler->getForm();
        $changeCountriesZoneForm = $this->createForm(ChangeCountriesZoneType::class);

        return $this->render('@PrestaShop/Admin/Improve/International/Country/index.html.twig', [
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'countryGrid' => $this->presentGrid($countryGrid),
            'countryOptionsForm' => $countryOptionsForm->createView(),
            'changeCountriesZoneForm' => $changeCountriesZoneForm->createView(),
            'enableSidebar' => true,
            'layoutHeaderToolbarBtn' => $this->getCountryToolbarButtons(),
        ]);
    }

    /**
     * Persists the "Country options" block configuration.
     */
    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller')) && is_granted('create', request.get('_legacy_controller')) && is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index', message: 'You do not have permission to edit this.')]
    public function saveOptionsAction(
        Request $request,
        #[Autowire(service: 'prestashop.admin.country.options.form_handler')]
        ConfigurationFormHandlerInterface $countryOptionsFormHandler
    ): Response {
        $form = $countryOptionsFormHandler->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saveErrors = $countryOptionsFormHandler->save($form->getData());

            if (0 === count($saveErrors)) {
                $this->addFlash('success', $this->trans('Update successful', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_countries_index');
            }

            $this->addFlashErrors($saveErrors);
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    /**
     * Show "Add new" country form and handles its submit.
     *
     * @param Request $request
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('create', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index', message: 'You need permission to create new country.')]
    public function createAction(
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.country_form_builder')]
        FormBuilderInterface $countryFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.country_form_handler')]
        FormHandlerInterface $countryFormHandler
    ): Response {
        $countryForm = $countryFormBuilder->getForm();
        $countryForm->handleRequest($request);

        try {
            $handleResult = $countryFormHandler->handle($countryForm);

            if (null !== $handleResult->getIdentifiableObjectId()) {
                $this->addFlash('success', $this->trans('Successful creation', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_countries_index');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->render('@PrestaShop/Admin/Improve/International/Country/create.html.twig', [
            'countryForm' => $countryForm->createView(),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'enableSidebar' => true,
            'layoutTitle' => $this->trans('New country', [], 'Admin.Navigation.Menu'),
        ]);
    }

    /**
     * Displays country edit form and handles its submit.
     *
     * @param int $countryId
     * @param Request $request
     *
     * @return Response
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index', message: 'You need permission to edit this.')]
    public function editAction(
        int $countryId,
        Request $request,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.builder.country_form_builder')]
        FormBuilderInterface $countryFormBuilder,
        #[Autowire(service: 'prestashop.core.form.identifiable_object.handler.country_form_handler')]
        FormHandlerInterface $countryFormHandler
    ): Response {
        try {
            /** @var CountryForEditing $editableCountry */
            $editableCountry = $this->dispatchQuery(new GetCountryForEditing($countryId));

            $countryForm = $countryFormBuilder->getFormFor($countryId);
            $countryForm->handleRequest($request);
            $result = $countryFormHandler->handleFor($countryId, $countryForm);

            if ($result->isSubmitted() && $result->isValid()) {
                $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));

                return $this->redirectToRoute('admin_countries_index');
            }
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->render('@PrestaShop/Admin/Improve/International/Country/edit.html.twig', [
            'enableSidebar' => true,
            'countryForm' => $countryForm->createView(),
            'help_link' => $this->generateSidebarLink($request->attributes->get('_legacy_controller')),
            'countryName' => $editableCountry->getLocalizedNames()[$this->getLanguageContext()->getId()],
        ]);
    }

    /**
     * Deletes country.
     *
     * @param int $countryId
     *
     * @return RedirectResponse
     */
    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index', message: 'You need permission to delete this.')]
    public function deleteAction(int $countryId): RedirectResponse
    {
        try {
            $this->dispatchCommand(new DeleteCountryCommand($countryId));
            $this->addFlash('success', $this->trans('Successful deletion.', [], 'Admin.Notifications.Success'));
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));

            return $this->redirectToRoute('admin_countries_index');
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index')]
    public function toggleStatusAction(int $countryId): RedirectResponse
    {
        try {
            $this->dispatchCommand(new ToggleCountryStatusCommand($countryId));
            $this->addFlash(
                'success',
                $this->trans('The status has been successfully updated.', [], 'Admin.Notifications.Success')
            );
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index')]
    public function bulkEnableAction(Request $request): RedirectResponse
    {
        $countryIds = $this->getBulkCountriesFromRequest($request);

        try {
            $this->dispatchCommand(new BulkToggleCountriesStatusCommand(true, $countryIds));
            $this->addFlash(
                'success',
                $this->trans('The status has been successfully updated.', [], 'Admin.Notifications.Success')
            );
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index')]
    public function bulkDisableAction(Request $request): RedirectResponse
    {
        $countryIds = $this->getBulkCountriesFromRequest($request);

        try {
            $this->dispatchCommand(new BulkToggleCountriesStatusCommand(false, $countryIds));
            $this->addFlash(
                'success',
                $this->trans('The status has been successfully updated.', [], 'Admin.Notifications.Success')
            );
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index')]
    public function bulkUpdateZoneAction(Request $request): RedirectResponse
    {
        $changeCountriesZoneForm = $this->createForm(ChangeCountriesZoneType::class);
        $changeCountriesZoneForm->handleRequest($request);

        $data = $changeCountriesZoneForm->getData();

        try {
            $this->dispatchCommand(
                new BulkUpdateCountryZoneCommand($data['country_ids'], (int) $data['new_zone_id'])
            );

            $this->addFlash('success', $this->trans('Successful update', [], 'Admin.Notifications.Success'));
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        } catch (Exception $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    /**
     * Deletes countries in bulk action
     *
     * @param Request $request
     *
     * @return RedirectResponse
     */
    #[DemoRestricted(redirectRoute: 'admin_countries_index')]
    #[AdminSecurity("is_granted('delete', request.get('_legacy_controller'))", redirectRoute: 'admin_countries_index')]
    public function bulkDeleteAction(Request $request): RedirectResponse
    {
        $countryIds = $this->getBulkCountriesFromRequest($request);

        try {
            $this->dispatchCommand(new BulkDeleteCountriesCommand($countryIds));

            $this->addFlash(
                'success',
                $this->trans('The selection has been successfully deleted.', [], 'Admin.Notifications.Success')
            );
        } catch (BulkCountryException $e) {
            $errorMessages = $this->getErrorMessages($e);
            $this->addFlashErrors(array_unique(array_map(
                fn (Throwable $exception): string => $this->getErrorMessageForException($exception, $errorMessages),
                $e->getExceptions()
            )));
        } catch (CountryException $e) {
            $this->addFlash('error', $this->getErrorMessageForException($e, $this->getErrorMessages($e)));
        }

        return $this->redirectToRoute('admin_countries_index');
    }

    /**
     * @return array
     */
    protected function getCountryToolbarButtons(): array
    {
        return [
            'add' => [
                'href' => $this->generateUrl('admin_countries_create'),
                'desc' => $this->trans('Add new country', [], 'Admin.International.Feature'),
                'icon' => 'add_circle_outline',
            ],
        ];
    }

    /**
     * Returns country error messages mapping.
     *
     * @param Exception $e
     *
     * @return array
     */
    protected function getErrorMessages(Exception $e): array
    {
        return [
            CountryValidationException::class => $this->trans('An error occurred while saving the country.', [], 'Admin.International.Notification') . ' ' . $e->getMessage(),
            BulkCountryException::class => [
                BulkCountryException::FAILED_BULK_UPDATE_STATUS => $this->trans(
                    'An error occurred when updating the status for one or several countries.',
                    [],
                    'Admin.International.Feature'
                ),
                BulkCountryException::FAILED_BULK_UPDATE_ZONE => $this->trans(
                    'An error occurred when updating the zone for one or several countries.',
                    [],
                    'Admin.International.Feature'
                ),
                BulkCountryException::FAILED_BULK_DELETE => $this->trans(
                    'An error occurred while deleting one or several countries.',
                    [],
                    'Admin.International.Feature'
                ),
            ],
            CountryException::class => $this->trans(
                'An unexpected error occurred.',
                [],
                'Admin.Notifications.Error'
            ),
            CountryNotFoundException::class => $this->trans(
                'This country does not exist.',
                [],
                'Admin.International.Feature'
            ),
            CannotEditCountryException::class => [
                CannotEditCountryException::FAILED_TO_UPDATE_COUNTRY => $this->trans(
                    'Failed to update country.',
                    [],
                    'Admin.International.Feature'
                ),
                CannotEditCountryException::UNKNOWN_EXCEPTION => $this->trans(
                    'Failed to update country. An unexpected error occurred.',
                    [],
                    'Admin.International.Feature'
                ),
            ],
            CannotToggleCountryStatusException::class => $this->trans(
                'Failed to update country status.',
                [],
                'Admin.International.Feature'
            ),
            CountryConstraintException::class => $this->trans(
                'Country contains invalid field values.',
                [],
                'Admin.International.Feature'
            ),
            DuplicateCountryIsoCodeException::class => $this->trans(
                'This ISO code already exists. You cannot create two countries with the same ISO code.',
                [],
                'Admin.International.Notification'
            ),
            DeleteCountryException::class => $this->trans(
                'Country cannot be deleted.',
                [],
                'Admin.International.Feature'
            ),
            CannotDeleteCountryException::class => [
                CannotDeleteCountryException::DEFAULT_COUNTRY => $this->trans(
                    'You cannot delete the default country of a store.',
                    [],
                    'Admin.International.Notification'
                ),
            ],
            ZoneNotFoundException::class => $this->trans(
                'The object cannot be loaded (or found).',
                [],
                'Admin.Notifications.Error'
            ),
            ZoneException::class => $this->trans(
                'The object cannot be loaded (the identifier is missing or invalid)',
                [],
                'Admin.Notifications.Error'
            ),
        ];
    }

    /**
     * @return int[]
     */
    private function getBulkCountriesFromRequest(Request $request): array
    {
        return array_map('intval', $request->request->all('country_bulk'));
    }
}

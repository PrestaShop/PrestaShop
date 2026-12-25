<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\Controller\Admin\Improve\Design;

use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\CancelThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsBatchCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\StartThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShopBundle\Controller\Admin\PrestaShopAdminController;
use PrestaShopBundle\Form\Admin\Improve\Design\ImageSettings\RegenerateThumbnailsType;
use PrestaShopBundle\Security\Attribute\AdminSecurity;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Handles the AJAX lifecycle of thumbnail regeneration: start, batch processing
 * and cancellation. Delegates regeneration operations to CQRS commands.
 */
class ThumbnailRegenerationController extends PrestaShopAdminController
{
    /**
     * Validate the regeneration form and initialize a run without performing image operations.
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function startThumbnailRegenerationAction(
        Request $request,
        EmployeeContext $employeeContext,
        ShopContext $shopContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }

        $data = $request->request->all();

        if (!$this->isThumbnailIdentifier($data['requestId'] ?? null)) {
            return $this->thumbnailInvalidRequest();
        }

        $form = $this->createForm(RegenerateThumbnailsType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $errors = [];

            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            return $this->thumbnailErrorResponse(
                $errors ?: [$this->trans('Invalid form data.', [], 'Admin.Notifications.Error')],
                0,
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        return $this->thumbnailCommandResponse(new StartThumbnailRegenerationCommand(
            $data['requestId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
            (string) $form->get('image')->getData(),
            (int) $form->get('image-type')->getData(),
            (bool) $form->get('erase-previous-images')->getData(),
            $shopContext->getShopConstraint(),
            $shopContext->getId(),
        ), $logger);
    }

    /**
     * Request the next batch of an existing run.
     * The persisted state determines the current domain and phase.
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function regenerateThumbnailsBatchAction(
        Request $request,
        EmployeeContext $employeeContext,
        ShopContext $shopContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }

        $data = $request->request->all();
        $sequence = filter_var($data['sequence'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $limit = filter_var($data['limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

        if (!$this->isThumbnailIdentifier($data['runId'] ?? null) || $sequence === false || $limit === false) {
            return $this->thumbnailInvalidRequest();
        }

        return $this->thumbnailCommandResponse(new RegenerateThumbnailsBatchCommand(
            $data['runId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
            $sequence,
            $limit,
            $shopContext->getShopConstraint(),
            $shopContext->getId(),
        ), $logger);
    }

    /**
     * Cancel an existing run without reverting completed image operations.
     */
    #[AdminSecurity("is_granted('update', request.get('_legacy_controller'))", jsonResponse: true)]
    public function cancelThumbnailRegenerationAction(
        Request $request,
        EmployeeContext $employeeContext,
        #[Autowire(service: 'logger')]
        LoggerInterface $logger,
    ): JsonResponse {
        if ($error = $this->thumbnailRequestError($request)) {
            return $error;
        }

        $data = $request->request->all();

        if (!$this->isThumbnailIdentifier($data['runId'] ?? null)) {
            return $this->thumbnailInvalidRequest();
        }

        return $this->thumbnailCommandResponse(new CancelThumbnailRegenerationCommand(
            $data['runId'],
            $employeeContext->getEmployee()?->getId() ?? 0,
        ), $logger);
    }

    private function thumbnailRequestError(Request $request): ?JsonResponse
    {
        // DemoRestricted redirects to HTML; use the existing JSON-action pattern instead.
        if ($this->isDemoModeEnabled()) {
            return $this->thumbnailErrorResponse(
                [$this->trans('This functionality has been disabled.', [], 'Admin.Notifications.Error')],
                RegenerateThumbnailsException::PROCESS_FORBIDDEN,
                Response::HTTP_FORBIDDEN
            );
        }

        $token = $request->request->all()['_token'] ?? null;

        if (!is_string($token) || !$this->isCsrfTokenValid('thumbnail_regeneration', $token)) {
            return $this->thumbnailErrorResponse(
                [$this->trans('Invalid security token', [], 'Admin.Notifications.Error')],
                RegenerateThumbnailsException::PROCESS_FORBIDDEN,
                Response::HTTP_FORBIDDEN
            );
        }

        return null;
    }

    private function isThumbnailIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{32}$/D', $value) === 1;
    }

    private function thumbnailInvalidRequest(): JsonResponse
    {
        return $this->thumbnailErrorResponse(
            [$this->trans('Invalid request.', [], 'Admin.Notifications.Error')],
            0,
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    /**
     * @param string[] $errors
     */
    private function thumbnailErrorResponse(array $errors, int $code, int $status, ?string $cancellableRunId = null): JsonResponse
    {
        $data = ['status' => 'failed', 'errorCode' => $code, 'errors' => $errors];

        if ($cancellableRunId !== null) {
            $data['cancellableRunId'] = $cancellableRunId;
        }

        return new JsonResponse($data, $status);
    }

    /**
     * Dispatch a regeneration command and map its result or exception to an HTTP response.
     * Technical error details are logged rather than exposed to the client.
     */
    private function thumbnailCommandResponse(object $command, LoggerInterface $logger): JsonResponse
    {
        try {
            $state = $this->dispatchCommand($command)->toArray();

            if ($state['status'] === 'failed') {
                $logger->error('Thumbnail regeneration failed.', ['runId' => $state['runId'], 'errors' => $state['errors']]);
                $state['errors'] = [$this->thumbnailErrorMessage($state['errorCode'], $state['phase'] ?? null)];

                return new JsonResponse($state, $this->thumbnailErrorStatus($state['errorCode']));
            }

            return new JsonResponse($state);
        } catch (RegenerateThumbnailsException $e) {
            $code = $e->getCode();
            $logger->error('Thumbnail regeneration request failed.', ['exception' => $e]);

            // Only a start conflict may offer cancellation of the employee's previous run.
            $cancellableRunId = $command instanceof StartThumbnailRegenerationCommand
                && $code === RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING
                ? $e->getCancellableRunId()
                : null;

            return $this->thumbnailErrorResponse(
                [$this->thumbnailErrorMessage($code)],
                $code,
                $this->thumbnailErrorStatus($code),
                $cancellableRunId
            );
        } catch (Throwable $e) {
            $logger->error('Unexpected thumbnail regeneration error.', ['exception' => $e]);

            return $this->thumbnailErrorResponse([$this->thumbnailErrorMessage(0)], 0, Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function thumbnailErrorStatus(int $code): int
    {
        return match ($code) {
            RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING,
            RegenerateThumbnailsException::INVALID_SEQUENCE,
            RegenerateThumbnailsException::PROCESS_INTERRUPTED,
            RegenerateThumbnailsException::CONTEXT_CHANGED => Response::HTTP_CONFLICT,
            RegenerateThumbnailsException::PROCESS_NOT_FOUND => Response::HTTP_GONE,
            RegenerateThumbnailsException::PROCESS_FORBIDDEN => Response::HTTP_FORBIDDEN,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
    }

    private function thumbnailErrorMessage(int $code, ?string $phase = null): string
    {
        return match ($code) {
            RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING => $this->trans('Another thumbnail regeneration is already running.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_NOT_FOUND => $this->trans('The thumbnail regeneration has expired or is no longer available. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_FORBIDDEN => $this->trans('Access denied.', [], 'Admin.Notifications.Error'),
            RegenerateThumbnailsException::INVALID_SEQUENCE => $this->trans('The thumbnail regeneration request is out of sequence. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::PROCESS_INTERRUPTED => $this->trans('The previous thumbnail batch was interrupted. Start a new regeneration.', [], 'Admin.Design.Notification'),
            RegenerateThumbnailsException::CONTEXT_CHANGED => $this->trans('The shop context or image settings have changed. Start a new regeneration.', [], 'Admin.Design.Notification'),
            default => match ($phase) {
                'prepare' => $this->trans('An error occurred while preparing images for thumbnail regeneration. See the log files for details.', [], 'Admin.Design.Notification'),
                'delete_root', 'delete_products' => $this->trans('An error occurred while deleting previous thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
                'generate' => $this->trans('An error occurred while generating thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
                'watermark' => $this->trans('An error occurred while applying watermarks. See the log files for details.', [], 'Admin.Design.Notification'),
                'placeholders' => $this->trans('An error occurred while generating placeholder images. See the log files for details.', [], 'Admin.Design.Notification'),
                default => $this->trans('An error occurred while regenerating thumbnails. See the log files for details.', [], 'Admin.Design.Notification'),
            },
        };
    }
}

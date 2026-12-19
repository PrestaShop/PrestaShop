<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Controller\Admin\Improve\Design;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Context\EmployeeContext;
use PrestaShop\PrestaShop\Core\Context\ShopContext;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\CancelThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\RegenerateThumbnailsBatchCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Command\StartThumbnailRegenerationCommand;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\Exception\RegenerateThumbnailsException;
use PrestaShop\PrestaShop\Core\Domain\ImageSettings\QueryResult\ThumbnailRegenerationState;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use PrestaShopBundle\Controller\Admin\Improve\Design\ThumbnailRegenerationController;
use Psr\Log\NullLogger;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

class ThumbnailRegenerationControllerTest extends TestCase
{
    #[DataProvider('provideForbiddenRequests')]
    public function testForbiddenRequestDoesNotDispatch(string $action, bool $validCsrf, bool $demo): void
    {
        $controller = $this->ajaxController($validCsrf, $demo);
        $controller->expects(self::never())->method('dispatchCommand');
        $controller->expects(self::never())->method('createForm');
        $arguments = [$this->batchRequest(), $this->createMock(EmployeeContext::class)];
        if ($action !== 'cancelThumbnailRegenerationAction') {
            $arguments[] = $this->shopContext();
        }
        $arguments[] = new NullLogger();

        $response = $controller->$action(...$arguments);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame([
            'status' => 'failed',
            'errorCode' => RegenerateThumbnailsException::PROCESS_FORBIDDEN,
            'errors' => [$demo ? 'This functionality has been disabled.' : 'Invalid security token'],
        ], json_decode($response->getContent(), true));
    }

    public static function provideForbiddenRequests(): iterable
    {
        foreach (['startThumbnailRegenerationAction', 'regenerateThumbnailsBatchAction', 'cancelThumbnailRegenerationAction'] as $action) {
            yield $action . ' invalid CSRF' => [$action, false, false];
            yield $action . ' demo mode' => [$action, true, true];
        }
    }

    public function testInvalidStartFormDoesNotReserveRun(): void
    {
        $controller = $this->ajaxController();
        $form = $this->createMock(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(false);
        $form->method('getErrors')->willReturn(new FormErrorIterator($form, []));
        $controller->method('createForm')->willReturn($form);
        $controller->expects(self::never())->method('dispatchCommand');
        $request = $this->batchRequest();
        $request->request->set('requestId', str_repeat('b', 32));

        self::assertSame(422, $controller->startThumbnailRegenerationAction($request, $this->createMock(EmployeeContext::class), $this->shopContext(), new NullLogger())->getStatusCode());
    }

    public function testBatchRejectsInvalidLimitBeforeDispatch(): void
    {
        $controller = $this->ajaxController();
        $controller->expects(self::never())->method('dispatchCommand');
        $request = $this->batchRequest();
        $request->request->set('limit', 101);

        self::assertSame(422, $controller->regenerateThumbnailsBatchAction($request, $this->createMock(EmployeeContext::class), $this->shopContext(), new NullLogger())->getStatusCode());
    }

    #[DataProvider('provideFailedStates')]
    public function testFailedStateDoesNotExposeDetails(?string $phase, int $code, int $status, string $message): void
    {
        $controller = $this->ajaxController();
        $controller->expects(self::once())->method('dispatchCommand')
            ->with(self::callback(static fn ($command): bool => $command instanceof RegenerateThumbnailsBatchCommand && $command->sequence === 1 && $command->limit === 1))
            ->willReturn(new ThumbnailRegenerationState(['runId' => str_repeat('a', 32), 'status' => 'failed', 'phase' => $phase, 'errorCode' => $code, 'errors' => ['/private/server/path']]));

        $response = $controller->regenerateThumbnailsBatchAction($this->batchRequest(), $this->createMock(EmployeeContext::class), $this->shopContext(), new NullLogger());

        self::assertSame($status, $response->getStatusCode());
        self::assertStringNotContainsString('/private/server/path', $response->getContent());
        $data = json_decode($response->getContent(), true);
        self::assertSame('failed', $data['status']);
        self::assertSame([$message], $data['errors']);
    }

    public static function provideFailedStates(): iterable
    {
        yield 'prepare' => ['prepare', 0, 500, 'An error occurred while preparing images for thumbnail regeneration. See the log files for details.'];
        yield 'delete root' => ['delete_root', 0, 500, 'An error occurred while deleting previous thumbnails. See the log files for details.'];
        yield 'delete products' => ['delete_products', 0, 500, 'An error occurred while deleting previous thumbnails. See the log files for details.'];
        yield 'generate' => ['generate', 0, 500, 'An error occurred while generating thumbnails. See the log files for details.'];
        yield 'watermark' => ['watermark', 0, 500, 'An error occurred while applying watermarks. See the log files for details.'];
        yield 'placeholders' => ['placeholders', 0, 500, 'An error occurred while generating placeholder images. See the log files for details.'];
        yield 'no phase' => [null, 0, 500, 'An error occurred while regenerating thumbnails. See the log files for details.'];
        yield 'unknown phase' => ['unknown', 0, 500, 'An error occurred while regenerating thumbnails. See the log files for details.'];
        yield 'code takes priority' => ['generate', RegenerateThumbnailsException::CONTEXT_CHANGED, 409, 'The shop context or image settings have changed. Start a new regeneration.'];
    }

    public function testMissingRunIsGoneWithoutExposingException(): void
    {
        $controller = $this->ajaxController();
        $controller->method('dispatchCommand')->willThrowException(new RegenerateThumbnailsException('private cache path', RegenerateThumbnailsException::PROCESS_NOT_FOUND));

        $response = $controller->cancelThumbnailRegenerationAction($this->batchRequest(), $this->createMock(EmployeeContext::class), new NullLogger());

        self::assertSame(410, $response->getStatusCode());
        self::assertStringNotContainsString('private cache path', $response->getContent());
    }

    #[DataProvider('provideStartConflicts')]
    public function testOnlyStartConflictExposesCancellableRun(?string $runId, int $code): void
    {
        $controller = $this->ajaxController();
        $form = $this->createMock(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(true);
        $form->method('get')->willReturnCallback(function (string $name): FormInterface {
            $field = $this->createMock(FormInterface::class);
            $field->method('getData')->willReturn(match ($name) {
                'image' => 'categories',
                'image-type' => 0,
                'erase-previous-images' => false,
                default => throw new InvalidArgumentException('Unexpected form field: ' . $name),
            });

            return $field;
        });
        $controller->method('createForm')->willReturn($form);
        $controller->expects(self::once())->method('dispatchCommand')
            ->with(self::isInstanceOf(StartThumbnailRegenerationCommand::class))
            ->willThrowException(new RegenerateThumbnailsException('private state', $code, null, $runId));
        $request = $this->batchRequest();
        $request->request->set('requestId', str_repeat('b', 32));

        $response = $controller->startThumbnailRegenerationAction($request, $this->createMock(EmployeeContext::class), $this->shopContext(), new NullLogger());
        $data = json_decode($response->getContent(), true);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('failed', $data['status']);
        self::assertSame($code, $data['errorCode']);
        self::assertStringNotContainsString('private state', $response->getContent());
        if ($runId !== null && $code === RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING) {
            self::assertSame($runId, $data['cancellableRunId']);
        } else {
            self::assertArrayNotHasKey('cancellableRunId', $data);
        }
    }

    public static function provideStartConflicts(): iterable
    {
        yield 'own reservation' => [str_repeat('a', 32), RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING];
        yield 'undisclosed conflict' => [null, RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING];
        yield 'other error' => [str_repeat('a', 32), RegenerateThumbnailsException::INVALID_SEQUENCE];
    }

    public function testCancelConflictDoesNotExposeCancellableRun(): void
    {
        $controller = $this->ajaxController();
        $controller->method('dispatchCommand')->willThrowException(new RegenerateThumbnailsException('busy', RegenerateThumbnailsException::PROCESS_ALREADY_RUNNING, null, str_repeat('a', 32)));

        $response = $controller->cancelThumbnailRegenerationAction($this->batchRequest(), $this->createMock(EmployeeContext::class), new NullLogger());

        self::assertSame(409, $response->getStatusCode());
        self::assertArrayNotHasKey('cancellableRunId', json_decode($response->getContent(), true));
    }

    public function testCancelledStateIsReturnedWithoutShopContext(): void
    {
        $controller = $this->ajaxController();
        $state = ['runId' => str_repeat('a', 32), 'status' => 'cancelled', 'sequence' => 2, 'errorCode' => 0, 'errors' => []];
        $controller->expects(self::once())->method('dispatchCommand')
            ->with(self::callback(static fn ($command): bool => $command instanceof CancelThumbnailRegenerationCommand && $command->runId === $state['runId'] && $command->employeeId === 0))
            ->willReturn(new ThumbnailRegenerationState($state));

        $request = $this->batchRequest();
        $request->request->set('employeeId', 999);
        $response = $controller->cancelThumbnailRegenerationAction($request, $this->createMock(EmployeeContext::class), new NullLogger());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($state, json_decode($response->getContent(), true));
    }

    private function ajaxController(bool $validCsrf = true, bool $demo = false): ThumbnailRegenerationController&MockObject
    {
        $controller = $this->getMockBuilder(ThumbnailRegenerationController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createForm', 'dispatchCommand', 'trans', 'isCsrfTokenValid', 'isDemoModeEnabled'])
            ->getMock();
        $controller->method('trans')->willReturnArgument(0);
        $controller->method('isCsrfTokenValid')->willReturn($validCsrf);
        $controller->method('isDemoModeEnabled')->willReturn($demo);

        return $controller;
    }

    private function batchRequest(): Request
    {
        return Request::create('/images/batch', 'POST', ['_token' => 'token', 'runId' => str_repeat('a', 32), 'sequence' => 1, 'limit' => 1]);
    }

    private function shopContext(): ShopContext
    {
        $context = $this->createMock(ShopContext::class);
        $context->method('getShopConstraint')->willReturn(ShopConstraint::allShops());

        return $context;
    }
}

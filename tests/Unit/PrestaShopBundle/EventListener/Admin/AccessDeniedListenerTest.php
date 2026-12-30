<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\Admin;

use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\Common\Annotations\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\EventListener\Admin\AccessDeniedListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tests\Unit\PrestaShopBundle\EventListener\Admin\Fixtures\AdminSecurityController;

class AccessDeniedListenerTest extends TestCase
{
    public function testAttributeRedirects(): void
    {
        $event = $this->createEvent('attributeAction');
        $this->createListener(new AnnotationReader())->onKernelException($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin_attribute_redirect', $event->getResponse()->getTargetUrl());
    }

    public function testAnnotationStillRedirects(): void
    {
        $event = $this->createEvent('annotationAction');
        $this->createListener(new AnnotationReader())->onKernelException($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin_annotation_redirect', $event->getResponse()->getTargetUrl());
    }

    public function testMultilineAnnotationStillRedirects(): void
    {
        $event = $this->createEvent('multilineAnnotationAction');
        $this->createListener(new AnnotationReader())->onKernelException($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin_multiline_redirect', $event->getResponse()->getTargetUrl());
    }

    #[DataProvider('provideMethodsWithoutAnnotation')]
    public function testReaderIsNotCalledWhenTheDocblockHasNoAnnotation(string $method): void
    {
        $reader = $this->createMock(Reader::class);
        $reader->expects($this->never())->method('getMethodAnnotation');

        $event = $this->createEvent($method);
        $this->createListener($reader)->onKernelException($event);

        $this->assertNull($event->getResponse());
    }

    public static function provideMethodsWithoutAnnotation(): iterable
    {
        yield 'tags only' => ['unprotectedAction'];
        yield 'no docblock' => ['undocumentedAction'];
    }

    private function createListener(Reader $reader): AccessDeniedListener
    {
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route): string => '/' . $route);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new AccessDeniedListener($router, $translator, $requestStack, $reader);
    }

    private function createEvent(string $method): ExceptionEvent
    {
        $request = new Request();
        $request->attributes->set('_controller', AdminSecurityController::class . '::' . $method);

        return new ExceptionEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new AccessDeniedException()
        );
    }
}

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
use PrestaShopBundle\EventListener\Admin\AdminSecurityListener;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Tests\Unit\PrestaShopBundle\EventListener\Admin\Fixtures\AdminSecurityController;

class AdminSecurityListenerTest extends TestCase
{
    public function testAttributeDeniesAccess(): void
    {
        $listener = new AdminSecurityListener($this->createAuthChecker(false), new AnnotationReader());

        $this->expectException(AccessDeniedException::class);
        $listener->onKernelController($this->createEvent('attributeAction'));
    }

    public function testAnnotationStillDeniesAccess(): void
    {
        $listener = new AdminSecurityListener($this->createAuthChecker(false), new AnnotationReader());

        $deprecations = $this->collectDeprecations(function () use ($listener): void {
            try {
                $listener->onKernelController($this->createEvent('annotationAction'));
                $this->fail('The AdminSecurity annotation must still be enforced');
            } catch (AccessDeniedException $e) {
                $this->assertStringContainsString('AdminAnnotation', (string) $e->getAttributes()[0]);
            }
        });

        $this->assertStringContainsString('AdminSecurity annotation is deprecated', implode("\n", $deprecations));
    }

    #[DataProvider('provideAnnotationSpellings')]
    public function testEverySpellingOfTheAnnotationDeniesAccess(string $method, string $expectedAttribute): void
    {
        $listener = new AdminSecurityListener($this->createAuthChecker(false), new AnnotationReader());

        $this->collectDeprecations(function () use ($listener, $method, $expectedAttribute): void {
            try {
                $listener->onKernelController($this->createEvent($method));
                $this->fail(sprintf('The AdminSecurity annotation of %s must be enforced', $method));
            } catch (AccessDeniedException $e) {
                $this->assertStringContainsString($expectedAttribute, (string) $e->getAttributes()[0]);
            }
        });
    }

    public static function provideAnnotationSpellings(): iterable
    {
        yield 'arguments on the next line' => ['multilineAnnotationAction', 'AdminMultiline'];
        yield 'fully qualified class name' => ['fqcnAnnotationAction', 'AdminFqcn'];
        yield 'aliased import' => ['aliasedAnnotationAction', 'AdminAliased'];
    }

    public function testGrantedAccessThroughAttributeAndAnnotation(): void
    {
        $listener = new AdminSecurityListener($this->createAuthChecker(true), new AnnotationReader());

        $listener->onKernelController($this->createEvent('attributeAction'));
        $deprecations = $this->collectDeprecations(function () use ($listener): void {
            $listener->onKernelController($this->createEvent('annotationAction'));
        });

        $this->assertCount(1, $deprecations);
    }

    public function testReaderIsNotCalledWhenTheDocblockHasNoAnnotation(): void
    {
        $reader = $this->createMock(Reader::class);
        $reader->expects($this->never())->method('getMethodAnnotation');
        $listener = new AdminSecurityListener($this->createAuthChecker(true), $reader);

        $listener->onKernelController($this->createEvent('unprotectedAction'));
        $listener->onKernelController($this->createEvent('undocumentedAction'));
        $listener->onKernelController($this->createEvent('attributeAction'));
    }

    /**
     * @return string[]
     */
    private function collectDeprecations(callable $callable): array
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $callable();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    private function createAuthChecker(bool $granted): AuthorizationCheckerInterface
    {
        $authChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authChecker->method('isGranted')->willReturnCallback(
            static fn (mixed $attribute): bool => $attribute instanceof Expression ? $granted : true
        );

        return $authChecker;
    }

    private function createEvent(string $method): ControllerEvent
    {
        return new ControllerEvent(
            $this->createMock(HttpKernelInterface::class),
            [new AdminSecurityController(), $method],
            new Request(),
            HttpKernelInterface::MAIN_REQUEST
        );
    }
}

<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\API;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShopBundle\EventListener\API\SSLMiddlewareListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\HttpKernel\Profiler\ProfilerStorageInterface;

class SSLMiddlewareListenerTest extends TestCase
{
    #[DataProvider('getDebugRoutes')]
    public function testDebugRoutesAreForbiddenWhenDebugIsSecured(string $route): void
    {
        $listener = new SSLMiddlewareListener($this->createConfiguration(true), true);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->getResponseStatus($listener, $route, false));
        $this->assertSame(Response::HTTP_FORBIDDEN, $this->getResponseStatus($listener, $route, true));
    }

    #[DataProvider('getDebugRoutes')]
    public function testDebugRoutesAreAlwaysForbiddenWithoutDebug(string $route): void
    {
        $listener = new SSLMiddlewareListener($this->createConfiguration(false), false);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->getResponseStatus($listener, $route, false));
        $this->assertSame(Response::HTTP_FORBIDDEN, $this->getResponseStatus($listener, $route, true));
    }

    #[DataProvider('getDebugRoutes')]
    public function testDebugRoutesAreReachableWhenDebugIsNotSecured(string $route): void
    {
        $listener = new SSLMiddlewareListener($this->createConfiguration(false), true);

        $this->assertNull($this->getResponseStatus($listener, $route, false));
    }

    public static function getDebugRoutes(): iterable
    {
        yield ['_wdt'];
        yield ['_profiler'];
        yield ['_profiler_home'];
        yield ['_profiler_open_file'];
        yield ['_profiler_phpinfo'];
        yield ['_profiler_search_results'];
        yield ['_preview_error'];
    }

    public function testApiRoutesRequireHttps(): void
    {
        $listener = new SSLMiddlewareListener($this->createConfiguration(true), true);

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->getResponseStatus($listener, 'api_access_token', false));
        $this->assertNull($this->getResponseStatus($listener, 'api_access_token', true));
    }

    public function testProfilerIsDisabledWhenDebugIsSecured(): void
    {
        $profiler = new Profiler($this->createMock(ProfilerStorageInterface::class));
        $listener = new SSLMiddlewareListener($this->createConfiguration(true), true, $profiler);

        $listener->disableProfilerWhenSecured($this->createRequestEvent('api_access_token', true));
        $this->assertFalse($profiler->isEnabled());
    }

    public function testProfilerIsKeptWhenDebugIsNotSecured(): void
    {
        $profiler = new Profiler($this->createMock(ProfilerStorageInterface::class));
        $listener = new SSLMiddlewareListener($this->createConfiguration(false), true, $profiler);

        $listener->disableProfilerWhenSecured($this->createRequestEvent('api_access_token', true));
        $this->assertTrue($profiler->isEnabled());
    }

    private function getResponseStatus(SSLMiddlewareListener $listener, string $route, bool $secure): ?int
    {
        $event = $this->createRequestEvent($route, $secure);
        $listener->onKernelRequest($event);

        return $event->getResponse()?->getStatusCode();
    }

    private function createConfiguration(bool $forceDebugSecured): ConfigurationInterface
    {
        $configuration = $this->createMock(ConfigurationInterface::class);
        $configuration->method('get')->with('PS_ADMIN_API_FORCE_DEBUG_SECURED')->willReturn($forceDebugSecured ? '1' : '0');

        return $configuration;
    }

    private function createRequestEvent(string $route, bool $secure): RequestEvent
    {
        $request = Request::create(($secure ? 'https' : 'http') . '://shop.test/admin-api/some-path');
        $request->attributes->set('_route', $route);
        $request->server->set('SSL_PROTOCOL', $secure ? 'TLSv1.3' : null);

        return new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }
}

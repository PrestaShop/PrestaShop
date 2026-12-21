<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\Admin;

use PHPUnit\Framework\TestCase;
use PrestaShopBundle\EventListener\Admin\DebugToolbarListener;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class DebugToolbarListenerTest extends TestCase
{
    public function testDebugTokenIsRemovedForAnonymousVisitor(): void
    {
        $response = $this->dispatch(null, HttpKernelInterface::MAIN_REQUEST);

        $this->assertFalse($response->headers->has('X-Debug-Token'));
    }

    public function testDebugTokenIsKeptForLoggedInEmployee(): void
    {
        $response = $this->dispatch($this->createMock(UserInterface::class), HttpKernelInterface::MAIN_REQUEST);

        $this->assertSame('abc123', $response->headers->get('X-Debug-Token'));
    }

    public function testSubRequestIsIgnored(): void
    {
        $response = $this->dispatch(null, HttpKernelInterface::SUB_REQUEST);

        $this->assertSame('abc123', $response->headers->get('X-Debug-Token'));
    }

    private function dispatch(?UserInterface $user, int $requestType): Response
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);

        $response = new Response('<html><body></body></html>', Response::HTTP_OK, ['X-Debug-Token' => 'abc123']);
        $event = new ResponseEvent($this->createMock(HttpKernelInterface::class), Request::create('/login'), $requestType, $response);
        (new DebugToolbarListener($security))->onKernelResponse($event);

        return $response;
    }
}

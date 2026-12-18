<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShopBundle\EventListener\Admin;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * The debug toolbar is only reachable by logged-in employees, so it is not injected in the pages of anonymous
 * visitors (login, password reset) where it could not load. Their requests are still profiled.
 */
final class DebugToolbarListener
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && null === $this->security->getUser()) {
            $event->getResponse()->headers->remove('X-Debug-Token');
        }
    }
}

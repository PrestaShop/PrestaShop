<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\PrestaShopBundle\Routing\Linter;

use PrestaShopBundle\Security\Attribute\AdminSecurity;
use ReflectionMethod;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * A denied action redirecting to a route served by itself is denied again, looping until the browser gives up.
 */
class AdminSecurityRedirectLoopTest extends KernelTestCase
{
    public function testNoAdminSecurityRedirectsToItsOwnAction(): void
    {
        self::bootKernel();
        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');
        $routes = $router->getRouteCollection();

        $loops = [];
        foreach ($routes as $routeName => $route) {
            if (!str_starts_with($routeName, 'admin_')) {
                continue;
            }

            $controller = $route->getDefault('_controller');
            if (!is_string($controller) || !str_contains($controller, '::')) {
                continue;
            }

            [$class, $method] = explode('::', $controller, 2);
            if (!method_exists($class, $method)) {
                continue;
            }

            foreach ((new ReflectionMethod($class, $method))->getAttributes(AdminSecurity::class) as $attribute) {
                $redirectRoute = $attribute->newInstance()->getRedirectRoute();
                if ($redirectRoute !== null && $routes->get($redirectRoute)?->getDefault('_controller') === $controller) {
                    $loops[] = sprintf('%s redirects to %s', $routeName, $redirectRoute);
                }
            }
        }

        $this->assertSame([], array_values(array_unique($loops)));
    }
}

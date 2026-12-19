<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\EventListener\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShopBundle\EventListener\Admin\DatabaseToolsListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Yaml\Yaml;

class DatabaseToolsListenerTest extends TestCase
{
    #[DataProvider('databaseRoutes')]
    public function testDeploymentRestriction(array $attributes, int $requestType): void
    {
        $request = new Request(['_legacy_controller' => 'AdminOrders'], [], $attributes);
        $event = $this->createEvent($request, $requestType);
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->expects($this->exactly(2))
            ->method('get')
            ->with('_PS_DISABLE_BO_DATABASE_TOOLS_')
            ->willReturnOnConsecutiveCalls(false, true);

        $listener = new DatabaseToolsListener($configuration);
        $listener->onKernelController($event);

        $this->expectException(AccessDeniedHttpException::class);
        $listener->onKernelController($event);
    }

    public static function databaseRoutes(): iterable
    {
        $dir = dirname(__DIR__, 5) . '/src/PrestaShopBundle/Resources/config/routing/admin/configure/advanced_parameters/';
        foreach (['sql_request.yml', 'backup.yml'] as $file) {
            foreach (Yaml::parseFile($dir . $file) as $name => $route) {
                $attributes = ['_route' => $name] + $route['defaults'];
                yield $name => [$attributes, HttpKernelInterface::MAIN_REQUEST];
                yield $name . ' subrequest' => [$attributes, HttpKernelInterface::SUB_REQUEST];
            }
        }
    }

    public function testUnrelatedRouteIgnoresQueryAndFormParameters(): void
    {
        $request = new Request(
            ['_legacy_controller' => 'AdminRequestSql'],
            ['_legacy_controller' => 'AdminBackup'],
            ['_legacy_controller' => 'AdminOrders']
        );
        $configuration = $this->createMock(ShopConfigurationInterface::class);
        $configuration->expects($this->never())->method('get');

        (new DatabaseToolsListener($configuration))->onKernelController(
            $this->createEvent($request, HttpKernelInterface::MAIN_REQUEST)
        );
    }

    private function createEvent(Request $request, int $type): ControllerEvent
    {
        return new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            static fn () => null,
            $request,
            $type
        );
    }
}

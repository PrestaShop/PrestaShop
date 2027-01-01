<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Routing;

use Context;
use Cookie;
use Employee;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShopBundle\Entity\Repository\TabRepository;
use PrestaShopBundle\Routing\Converter\LegacyParametersConverter;
use PrestaShopBundle\Routing\LegacyRouterChecker;
use ReflectionMethod;

final class LegacyRouterCheckerTest extends TestCase
{
    /**
     * The session can identify a user before the legacy employee is loaded.
     */
    public function testShopSelectionIsSkippedForAnUnloadedEmployee(): void
    {
        // Simulate a shop selection with only the Symfony session identifying the employee.
        $employee = $this->createMock(Employee::class);
        $employee->method('isLoggedBack')->willReturn(true);
        $employee->expects(self::never())->method('hasAuthOnShop');
        $employee->expects(self::never())->method('getDefaultShopID');

        // Provide the context available during route matching.
        $context = new Context();
        $context->employee = $employee;
        $context->cookie = $this->createMock(Cookie::class);
        $context->cookie->method('__get')->with('shopContext')->willReturn('s-1');
        $legacyContext = $this->createStub(LegacyContext::class);
        $legacyContext->method('getContext')->willReturn($context);

        // Run the shop selection step before the controller is constructed.
        $checker = new LegacyRouterChecker($this->createStub(TabRepository::class), $this->createStub(HookDispatcherInterface::class), new LegacyParametersConverter(), $legacyContext);
        (new ReflectionMethod(LegacyRouterChecker::class, 'initLegacyShopContextFromCookie'))->invoke($checker);
    }
}

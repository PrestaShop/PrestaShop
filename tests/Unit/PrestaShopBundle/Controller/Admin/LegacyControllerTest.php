<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\PrestaShopBundle\Controller\Admin;

use AdminController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Adapter\LegacyContext;
use PrestaShop\PrestaShop\Core\ConfigurationInterface;
use PrestaShop\PrestaShop\Core\Security\Permission;
use PrestaShopBundle\Controller\Admin\LegacyController;
use PrestaShopBundle\Entity\Repository\TabRepository;
use PrestaShopBundle\Routing\LegacyControllerConstants;
use PrestaShopBundle\Security\Admin\RequestAttributes;
use PrestaShopBundle\Twig\Layout\MenuBuilder;
use PrestaShopBundle\Twig\Layout\SmartyVariablesFiller;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Which check decides if an employee can open a legacy page: the permission on its tab, or the viewAccess method
 * of the legacy controller when it has its own.
 */
class LegacyControllerTest extends TestCase
{
    private const CONTROLLER_NAME = 'AdminDummy';
    private const TAB_ID = 42;

    /**
     * A controller with its own viewAccess decides for the read action, whatever the permission on its tab says:
     * this is what a module relies on for a tab that cannot be granted in the permissions page.
     */
    public function testOverriddenViewAccessAllowsReadAction(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::never())->method('isGranted');
        $adminController = $this->createControllerWithViewAccess(true);
        $adminController->id = self::TAB_ID;

        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::READ));
    }

    public function testOverriddenViewAccessDeniesReadAction(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::never())->method('isGranted');
        $adminController = $this->createControllerWithViewAccess(false);
        $adminController->id = self::TAB_ID;

        $this->expectException(AccessDeniedHttpException::class);
        $this->initController($legacyController, $adminController, Permission::READ);
    }

    /**
     * viewAccess only speaks for the read action, the other actions are checked on the tab.
     */
    public function testOverriddenViewAccessIsNotUsedForOtherActions(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::once())->method('isGranted')->with(Permission::UPDATE, self::CONTROLLER_NAME)->willReturn(false);
        $adminController = $this->createControllerWithViewAccess(true);
        $adminController->id = self::TAB_ID;

        $this->expectException(AccessDeniedHttpException::class);
        $this->initController($legacyController, $adminController, Permission::UPDATE);
    }

    /**
     * A controller that only has its own tab slug is not always associated to a tab (AdminSearch): its read access
     * is the default viewAccess, based on this slug.
     */
    #[DataProvider('provideAccess')]
    public function testOverriddenTabSlugRelyOnViewAccessForReadAction(bool $isAllowed): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::never())->method('isGranted');
        $adminController = $this->createControllerWithTabSlug($isAllowed);

        if (!$isAllowed) {
            $this->expectException(AccessDeniedHttpException::class);
        }
        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::READ));
    }

    public function testOverriddenTabSlugIsTheSubjectOfOtherActions(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::once())->method('isGranted')->with(Permission::DELETE, 'ADMINOTHER_')->willReturn(true);
        $adminController = $this->createControllerWithTabSlug(false);
        $adminController->id = self::TAB_ID;

        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::DELETE));
    }

    #[DataProvider('provideAccess')]
    public function testControllerWithoutOverrideIsCheckedOnItsTab(bool $isAllowed): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::once())->method('isGranted')->with(Permission::READ, self::CONTROLLER_NAME)->willReturn($isAllowed);
        $adminController = $this->createPlainController();
        $adminController->id = self::TAB_ID;

        if (!$isAllowed) {
            $this->expectException(AccessDeniedHttpException::class);
        }
        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::READ));
    }

    public function testControllerWithoutTabIsAllowed(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::never())->method('isGranted');
        $adminController = $this->createPlainController();

        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::READ));
    }

    public function testAnonymousControllerIsNotChecked(): void
    {
        $legacyController = $this->createLegacyController();
        $legacyController->expects(self::never())->method('isGranted');
        $adminController = $this->createControllerWithViewAccess(false);
        $adminController->id = self::TAB_ID;

        self::assertSame($adminController, $this->initController($legacyController, $adminController, Permission::READ, true));
    }

    public static function provideAccess(): iterable
    {
        yield 'allowed' => [true];
        yield 'denied' => [false];
    }

    private function initController(LegacyController $legacyController, AdminController $adminController, string $action, bool $isAnonymous = false): AdminController
    {
        $request = new Request();
        $request->attributes->set(LegacyControllerConstants::INSTANCE_ATTRIBUTE, $adminController);
        $request->attributes->set(LegacyControllerConstants::CONTROLLER_NAME_ATTRIBUTE, self::CONTROLLER_NAME);
        $request->attributes->set(LegacyControllerConstants::CONTROLLER_ACTION_ATTRIBUTE, $action);
        $request->attributes->set(RequestAttributes::ANONYMOUS_CONTROLLER_ATTRIBUTE, $isAnonymous);

        return (new ReflectionMethod(LegacyController::class, 'initController'))->invoke($legacyController, $request, []);
    }

    private function createLegacyController(): LegacyController&MockObject
    {
        return $this->getMockBuilder(LegacyController::class)
            ->setConstructorArgs([
                $this->createMock(TabRepository::class),
                $this->createMock(LegacyContext::class),
                $this->createMock(SmartyVariablesFiller::class),
                $this->createMock(ConfigurationInterface::class),
                $this->createMock(MenuBuilder::class),
            ])
            ->onlyMethods(['dispatchHookWithParameters', 'isGranted'])
            ->getMock();
    }

    private function createControllerWithViewAccess(bool $isAllowed): AdminController
    {
        return new class($isAllowed) extends AdminController {
            public function __construct(private readonly bool $isAllowed)
            {
            }

            public function viewAccess($disable = false)
            {
                return $this->isAllowed;
            }

            public function setMedia($isNewTheme = false)
            {
            }
        };
    }

    private function createControllerWithTabSlug(bool $isAllowed): AdminController
    {
        return new class($isAllowed) extends AdminController {
            public function __construct(private readonly bool $isAllowed)
            {
            }

            public function getTabSlug()
            {
                return Permission::PREFIX_TAB . 'ADMINOTHER_';
            }

            // The default viewAccess asks for the view permission on the tab slug
            public function access($action, $disable = false)
            {
                return $this->isAllowed;
            }

            public function setMedia($isNewTheme = false)
            {
            }
        };
    }

    private function createPlainController(): AdminController
    {
        return new class() extends AdminController {
            public function __construct()
            {
            }

            public function setMedia($isNewTheme = false)
            {
            }
        };
    }
}

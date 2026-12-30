<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Security;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Security\Permission;

class PermissionTest extends TestCase
{
    public function testRoles(): void
    {
        $this->assertSame('ROLE_MOD_TAB_ADMINORDERS_CREATE', Permission::getTabRole('AdminOrders', Permission::CREATE));
        $this->assertSame('ROLE_MOD_TAB_ADMINORDERS_READ', Permission::getTabRole('AdminOrders', Permission::READ));
        $this->assertSame('ROLE_MOD_MODULE_PS_BANNER_UPDATE', Permission::getModuleRole('ps_banner', Permission::UPDATE));
        $this->assertSame('ROLE_MOD_MODULE_PS_BANNER_DELETE', Permission::getModuleRole('ps_banner', Permission::DELETE));
    }
}

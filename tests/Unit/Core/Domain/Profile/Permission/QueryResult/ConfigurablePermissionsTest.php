<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Unit\Core\Domain\Profile\Permission\QueryResult;

use PHPUnit\Framework\TestCase;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\QueryResult\ConfigurablePermissions;
use PrestaShop\PrestaShop\Core\Domain\Profile\Permission\ValueObject\ControllerPermission;

class ConfigurablePermissionsTest extends TestCase
{
    public function testGetBulkConfigurationReturnsTheWholeMap(): void
    {
        $bulkConfiguration = [
            1 => [
                ControllerPermission::VIEW => true,
                ControllerPermission::ADD => true,
                ControllerPermission::EDIT => true,
                ControllerPermission::DELETE => true,
                ControllerPermission::ALL => true,
            ],
            2 => [
                ControllerPermission::VIEW => true,
                ControllerPermission::ADD => false,
                ControllerPermission::EDIT => true,
                ControllerPermission::DELETE => false,
                ControllerPermission::ALL => false,
            ],
        ];

        $permissions = new ConfigurablePermissions(
            [],
            [],
            [],
            [],
            $bulkConfiguration,
            ControllerPermission::SUPPORTED_PERMISSIONS,
            1,
            true
        );

        $this->assertSame($bulkConfiguration, $permissions->getBulkConfiguration());
        $this->assertTrue($permissions->isBulkViewConfigurationEnabled(2));
        $this->assertFalse($permissions->isBulkAddConfigurationEnabled(2));
        $this->assertTrue($permissions->isBulkEditConfigurationEnabled(2));
        $this->assertFalse($permissions->isBulkDeleteConfigurationEnabled(2));
        $this->assertFalse($permissions->isBulkAllConfigurationEnabled(2));
    }
}

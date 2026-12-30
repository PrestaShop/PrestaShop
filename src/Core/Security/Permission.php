<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Security;

class Permission
{
    public const PREFIX_TAB = 'ROLE_MOD_TAB_';
    public const PREFIX_MODULE = 'ROLE_MOD_MODULE_';

    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';
    public const READ = 'read';

    public const LEVEL_READ = 1;
    public const LEVEL_UPDATE = 2;
    public const LEVEL_CREATE = 3;
    public const LEVEL_DELETE = 4;

    // This class should not be instanciated
    private function __construct()
    {
    }

    /**
     * @param string $action One of the CREATE, READ, UPDATE, DELETE constants
     */
    public static function getTabRole(string $className, string $action): string
    {
        return strtoupper(self::PREFIX_TAB . $className . '_' . $action);
    }

    /**
     * @param string $action One of the CREATE, READ, UPDATE, DELETE constants
     */
    public static function getModuleRole(string $technicalName, string $action): string
    {
        return strtoupper(self::PREFIX_MODULE . $technicalName . '_' . $action);
    }
}

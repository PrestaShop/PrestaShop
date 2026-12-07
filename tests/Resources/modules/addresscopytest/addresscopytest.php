<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

use Tests\Integration\Utility\AddressCopyTestHooks;

/**
 * Exercises the native ObjectModel hook pipeline during address duplication.
 */
final class AddressCopyTest extends Module
{
    public function __construct()
    {
        $this->name = 'addresscopytest';
        $this->version = '1.0.0';
        $this->author = 'PrestaShop';
        parent::__construct();
        $this->displayName = 'Address duplication test';
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook('actionObjectAddBefore')
            && $this->registerHook('actionObjectAddAfter');
    }

    public function hookActionObjectAddBefore(array $params): void
    {
        if ($params['object'] instanceof Address && null !== AddressCopyTestHooks::$beforeAdd) {
            (AddressCopyTestHooks::$beforeAdd)($params['object']);
        }
    }

    public function hookActionObjectAddAfter(array $params): void
    {
        if ($params['object'] instanceof Address && null !== AddressCopyTestHooks::$afterAdd) {
            (AddressCopyTestHooks::$afterAdd)($params['object']);
        }
    }
}

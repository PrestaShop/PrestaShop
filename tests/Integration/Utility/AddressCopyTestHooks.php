<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Utility;

use Closure;

/**
 * Callbacks shared by the address fixture module and its integration tests.
 */
final class AddressCopyTestHooks
{
    public static ?Closure $beforeAdd = null;
    public static ?Closure $afterAdd = null;
}

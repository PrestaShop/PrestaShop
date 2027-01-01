<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace PrestaShop\PrestaShop\Core\Theme;

use PrestaShop\PrestaShop\Core\Util\ArrayFinder;

interface ConfigReaderInterface
{
    /**
     * Read file properties
     *
     * @param string $name The theme name
     */
    public function read(string $name): ?ArrayFinder;
}

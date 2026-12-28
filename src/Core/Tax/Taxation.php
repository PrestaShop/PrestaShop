<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Tax;

/**
 * Where a sale is taxed, and whether the buyer's VAT number exempts it.
 */
final class Taxation
{
    /**
     * @param int $addressId 0 when the location does not come from a saved address
     */
    public function __construct(
        public readonly int $addressId,
        public readonly int $countryId,
        public readonly int $stateId,
        public readonly string $postcode,
        public readonly bool $vatExempt,
    ) {
    }
}

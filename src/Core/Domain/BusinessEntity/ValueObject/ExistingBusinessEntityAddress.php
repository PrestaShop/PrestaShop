<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject;

use PrestaShop\PrestaShop\Core\Domain\Address\Exception\AddressConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Address\ValueObject\AddressId;

final class ExistingBusinessEntityAddress
{
    private readonly AddressId $addressId;

    /**
     * @throws AddressConstraintException
     */
    public function __construct(
        int $addressId,
        private readonly bool $default,
    ) {
        $this->addressId = new AddressId($addressId);
    }

    public function getAddressId(): AddressId
    {
        return $this->addressId;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }
}

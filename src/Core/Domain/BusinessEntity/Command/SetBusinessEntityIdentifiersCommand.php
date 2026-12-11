<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Command;

use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\CommandHandler\SetBusinessEntityIdentifiersHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\Exception\BusinessEntityIdentifierConstraintException;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityId;
use PrestaShop\PrestaShop\Core\Domain\BusinessEntity\ValueObject\BusinessEntityIdentifierCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Replaces every business identifier of a business entity.
 *
 * @see SetBusinessEntityIdentifiersHandlerInterface
 */
final class SetBusinessEntityIdentifiersCommand
{
    private readonly BusinessEntityId $businessEntityId;

    private readonly BusinessEntityIdentifierCollection $identifiers;

    /**
     * @param array<array{businessIdentifierId: int, value: string}> $identifiers
     *
     * @throws BusinessEntityConstraintException
     * @throws BusinessEntityIdentifierConstraintException
     */
    public function __construct(
        int $businessEntityId,
        array $identifiers,
        private readonly ShopConstraint $shopConstraint,
    ) {
        $this->businessEntityId = new BusinessEntityId($businessEntityId);
        $this->identifiers = new BusinessEntityIdentifierCollection($identifiers);
    }

    public function getBusinessEntityId(): BusinessEntityId
    {
        return $this->businessEntityId;
    }

    public function getIdentifiers(): BusinessEntityIdentifierCollection
    {
        return $this->identifiers;
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }
}

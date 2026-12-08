<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query;

use PrestaShop\PrestaShop\Core\Domain\Language\ValueObject\LanguageId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * The visitors, guests and customers default groups of the constraint, with their name in the language.
 */
final class GetDefaultCustomerGroups
{
    private readonly LanguageId $languageId;

    public function __construct(
        private readonly ShopConstraint $shopConstraint,
        int $languageId,
    ) {
        $this->languageId = new LanguageId($languageId);
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }

    public function getLanguageId(): LanguageId
    {
        return $this->languageId;
    }
}

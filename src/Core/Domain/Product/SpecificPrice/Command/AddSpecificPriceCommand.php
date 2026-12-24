<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\Command;

use DateTime;
use DateTimeInterface;
use PrestaShop\PrestaShop\Core\Domain\Country\Exception\CountryConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\CountryId;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\CountryIdInterface;
use PrestaShop\PrestaShop\Core\Domain\Country\ValueObject\NoCountryId;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\CurrencyId;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\CurrencyIdInterface;
use PrestaShop\PrestaShop\Core\Domain\Currency\ValueObject\NoCurrencyId;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupIdInterface;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\NoGroupId;
use PrestaShop\PrestaShop\Core\Domain\Customer\ValueObject\NoCustomerId;
use PrestaShop\PrestaShop\Core\Domain\Exception\DomainConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\CombinationIdInterface;
use PrestaShop\PrestaShop\Core\Domain\Product\Combination\ValueObject\NoCombinationId;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\FixedPrice;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\FixedPriceInterface;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\InitialPrice;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\NoShopId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopId;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopIdInterface;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;
use PrestaShop\PrestaShop\Core\Util\DateTime\NullDateTime;

/**
 * Add specific price to a Product
 */
class AddSpecificPriceCommand
{
    /**
     * @var ProductId
     */
    private $productId;

    /**
     * @var Reduction
     */
    private $reduction;

    /**
     * @var bool
     */
    private $includesTax;

    /**
     * @var FixedPriceInterface
     */
    private $fixedPrice;

    /**
     * @var int
     */
    private $fromQuantity;

    /**
     * @var ShopIdInterface
     */
    private $shopId;

    /**
     * @var CombinationIdInterface
     */
    private $combinationId;

    /**
     * @var CurrencyIdInterface
     */
    private $currencyId;

    /**
     * @var CountryIdInterface
     */
    private $countryId;

    /**
     * @var GroupIdInterface
     */
    private $groupId;

    /**
     * @var int
     */
    private $customerId = 0;

    /**
     * @var DateTimeInterface
     *
     * @see DateTime
     * @see NullDateTime
     */
    private $dateTimeFrom;

    /**
     * @var DateTimeInterface
     *
     * @see DateTime
     * @see NullDateTime
     */
    private $dateTimeTo;

    /**
     * @param int $productId
     * @param string $reductionType
     * @param string $reductionValue
     * @param bool $includeTax
     * @param string $fixedPrice
     * @param int $fromQuantity
     * @param DateTimeInterface|null $dateTimeFrom null for no start date (stored as a NullDateTime)
     * @param DateTimeInterface|null $dateTimeTo null for no end date (stored as a NullDateTime)
     *
     * @throws DomainConstraintException
     * @throws ProductConstraintException
     */
    public function __construct(
        int $productId,
        string $reductionType,
        string $reductionValue,
        bool $includeTax,
        string $fixedPrice,
        int $fromQuantity,
        ?DateTimeInterface $dateTimeFrom,
        ?DateTimeInterface $dateTimeTo
    ) {
        $this->productId = new ProductId($productId);
        $this->reduction = new Reduction($reductionType, $reductionValue);
        $this->setFixedPrice($fixedPrice);
        $this->includesTax = $includeTax;
        $this->fromQuantity = $fromQuantity;
        $this->shopId = new NoShopId();
        $this->combinationId = new NoCombinationId();
        $this->currencyId = new NoCurrencyId();
        $this->groupId = new NoGroupId();
        $this->countryId = new NoCountryId();
        $this->setDateTimeFrom($dateTimeFrom);
        $this->setDateTimeTo($dateTimeTo);
    }

    /**
     * @return ProductId
     */
    public function getProductId(): ProductId
    {
        return $this->productId;
    }

    /**
     * @return Reduction
     */
    public function getReduction(): Reduction
    {
        return $this->reduction;
    }

    /**
     * @return bool
     */
    public function includesTax(): bool
    {
        return $this->includesTax;
    }

    /**
     * @return FixedPriceInterface
     */
    public function getFixedPrice(): FixedPriceInterface
    {
        return $this->fixedPrice;
    }

    /**
     * @return int
     */
    public function getFromQuantity(): int
    {
        return $this->fromQuantity;
    }

    /**
     * @return DateTimeInterface
     */
    public function getDateTimeFrom(): DateTimeInterface
    {
        return $this->dateTimeFrom;
    }

    /**
     * @param DateTimeInterface|null $dateTimeFrom null for no start date (stored as a NullDateTime)
     *
     * @see DateTime
     * @see NullDateTime
     *
     * @return AddSpecificPriceCommand
     */
    public function setDateTimeFrom(?DateTimeInterface $dateTimeFrom): self
    {
        $this->dateTimeFrom = $dateTimeFrom ?? new NullDateTime();

        return $this;
    }

    /**
     * @return DateTimeInterface
     */
    public function getDateTimeTo(): ?DateTimeInterface
    {
        return $this->dateTimeTo;
    }

    /**
     * @param DateTimeInterface|null $dateTimeTo null for no end date (stored as a NullDateTime)
     *
     * @see DateTime
     * @see NullDateTime
     *
     * @return AddSpecificPriceCommand
     */
    public function setDateTimeTo(?DateTimeInterface $dateTimeTo): self
    {
        $this->dateTimeTo = $dateTimeTo ?? new NullDateTime();

        return $this;
    }

    /**
     * @return ShopIdInterface
     */
    public function getShopId(): ShopIdInterface
    {
        return $this->shopId;
    }

    /**
     * @param int|null $shopId 0 or null for every shop
     *
     * @return $this
     */
    public function setShopId(?int $shopId): self
    {
        if (null === $shopId || NoShopId::NO_SHOP_ID === $shopId) {
            $this->shopId = new NoShopId();
        } else {
            $this->shopId = new ShopId($shopId);
        }

        return $this;
    }

    /**
     * @return CombinationIdInterface
     */
    public function getCombinationId(): CombinationIdInterface
    {
        return $this->combinationId;
    }

    /**
     * @param int|null $combinationId 0 or null for every combination
     *
     * @return $this
     */
    public function setCombinationId(?int $combinationId): self
    {
        if (null === $combinationId || NoCombinationId::NO_COMBINATION_ID === $combinationId) {
            $this->combinationId = new NoCombinationId();
        } else {
            $this->combinationId = new CombinationId($combinationId);
        }

        return $this;
    }

    /**
     * @return CurrencyIdInterface
     */
    public function getCurrencyId(): CurrencyIdInterface
    {
        return $this->currencyId;
    }

    /**
     * @param int|null $currencyId 0 or null for every currency
     *
     * @return $this
     */
    public function setCurrencyId(?int $currencyId): self
    {
        if (null === $currencyId || NoCurrencyId::NO_CURRENCY_ID === $currencyId) {
            $this->currencyId = new NoCurrencyId();
        } else {
            $this->currencyId = new CurrencyId($currencyId);
        }

        return $this;
    }

    /**
     * @return CountryIdInterface
     */
    public function getCountryId(): CountryIdInterface
    {
        return $this->countryId;
    }

    /**
     * @param int|null $countryId 0 or null for every country
     *
     * @return $this
     *
     * @throws CountryConstraintException
     */
    public function setCountryId(?int $countryId): self
    {
        if (null === $countryId || NoCountryId::NO_COUNTRY_ID_VALUE === $countryId) {
            $this->countryId = new NoCountryId();
        } else {
            $this->countryId = new CountryId($countryId);
        }

        return $this;
    }

    /**
     * @return GroupIdInterface
     */
    public function getGroupId(): GroupIdInterface
    {
        return $this->groupId;
    }

    /**
     * @param int|null $groupId 0 or null for every group
     *
     * @return $this
     */
    public function setGroupId(?int $groupId): self
    {
        if (null === $groupId || NoGroupId::NO_GROUP_ID === $groupId) {
            $this->groupId = new NoGroupId();
        } else {
            $this->groupId = new GroupId($groupId);
        }

        return $this;
    }

    /**
     * @return int
     */
    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    /**
     * @param int|null $customerId 0 or null for every customer
     *
     * @return $this
     */
    public function setCustomerId(?int $customerId): self
    {
        $this->customerId = $customerId ?? NoCustomerId::NO_CUSTOMER_ID_VALUE;

        return $this;
    }

    /**
     * @param string $value
     */
    private function setFixedPrice(string $value): void
    {
        if (InitialPrice::isInitialPriceValue($value)) {
            $this->fixedPrice = new InitialPrice();

            return;
        }

        $this->fixedPrice = new FixedPrice($value);
    }
}

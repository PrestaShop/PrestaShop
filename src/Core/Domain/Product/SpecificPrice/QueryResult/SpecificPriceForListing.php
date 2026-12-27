<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\QueryResult;

use DateTimeInterface;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Product\SpecificPrice\ValueObject\FixedPriceInterface;

class SpecificPriceForListing
{
    /**
     * @var int
     */
    private $specificPriceId;

    /**
     * @var string
     */
    private $reductionType;

    /**
     * @var DecimalNumber
     */
    private $reductionValue;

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
     * @var string|null
     */
    private $shopName;

    /**
     * @var string|null
     */
    private $currencyName;

    /**
     * @var string|null
     */
    private $currencyISOCode;

    /**
     * @var string|null
     */
    private $countryName;

    /**
     * @var string|null
     */
    private $groupName;

    /**
     * @var string|null
     */
    private $customerName;

    /**
     * @var string|null
     */
    private $combinationName;

    /**
     * @var DateTimeInterface
     */
    private $dateTimeFrom;

    /**
     * @var DateTimeInterface
     */
    private $dateTimeTo;

    /**
     * @param int $specificPriceId
     * @param string $reductionType
     * @param DecimalNumber $reductionValue
     * @param bool $includesTax
     * @param FixedPriceInterface $fixedPrice
     * @param int $fromQuantity
     * @param DateTimeInterface $dateTimeFrom
     * @param DateTimeInterface $dateTimeTo
     * @param string|null $combinationName
     * @param string|null $shop
     * @param string|null $currencyName
     * @param string|null $currencyISOCode
     * @param string|null $country
     * @param string|null $group
     * @param string|null $customer
     */
    public function __construct(
        int $specificPriceId,
        string $reductionType,
        DecimalNumber $reductionValue,
        bool $includesTax,
        FixedPriceInterface $fixedPrice,
        int $fromQuantity,
        DateTimeInterface $dateTimeFrom,
        DateTimeInterface $dateTimeTo,
        ?string $combinationName,
        ?string $shop,
        ?string $currencyName,
        ?string $currencyISOCode,
        ?string $country,
        ?string $group,
        ?string $customer
    ) {
        $this->specificPriceId = $specificPriceId;
        $this->reductionType = $reductionType;
        $this->reductionValue = $reductionValue;
        $this->includesTax = $includesTax;
        $this->fixedPrice = $fixedPrice;
        $this->fromQuantity = $fromQuantity;
        $this->dateTimeFrom = $dateTimeFrom;
        $this->dateTimeTo = $dateTimeTo;
        $this->combinationName = $combinationName;
        $this->shopName = $shop;
        $this->currencyName = $currencyName;
        $this->currencyISOCode = $currencyISOCode;
        $this->countryName = $country;
        $this->groupName = $group;
        $this->customerName = $customer;
    }

    public function getSpecificPriceId(): int
    {
        return $this->specificPriceId;
    }

    public function getReductionType(): string
    {
        return $this->reductionType;
    }

    public function getReductionValue(): DecimalNumber
    {
        return $this->reductionValue;
    }

    public function includesTax(): bool
    {
        return $this->includesTax;
    }

    public function getCombinationName(): ?string
    {
        return $this->combinationName;
    }

    public function getFixedPrice(): FixedPriceInterface
    {
        return $this->fixedPrice;
    }

    public function getFromQuantity(): int
    {
        return $this->fromQuantity;
    }

    public function getShopName(): ?string
    {
        return $this->shopName;
    }

    public function getCurrencyName(): ?string
    {
        return $this->currencyName;
    }

    public function getCurrencyISOCode(): ?string
    {
        return $this->currencyISOCode;
    }

    public function getCountryName(): ?string
    {
        return $this->countryName;
    }

    public function getGroupName(): ?string
    {
        return $this->groupName;
    }

    public function getCustomerName(): ?string
    {
        return $this->customerName;
    }

    public function getDateTimeFrom(): DateTimeInterface
    {
        return $this->dateTimeFrom;
    }

    public function getDateTimeTo(): DateTimeInterface
    {
        return $this->dateTimeTo;
    }
}

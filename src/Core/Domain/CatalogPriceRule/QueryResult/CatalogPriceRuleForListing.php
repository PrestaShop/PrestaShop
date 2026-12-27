<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\QueryResult;

use DateTimeInterface;
use PrestaShop\Decimal\DecimalNumber;

class CatalogPriceRuleForListing
{
    /**
     * @var int
     */
    private $catalogPriceRuleId;

    /**
     * @var string
     */
    private $catalogPriceRuleName;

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
    private $countryName;

    /**
     * @var string|null
     */
    private $groupName;

    /**
     * @var int
     */
    private $fromQuantity;

    /**
     * @var string
     */
    private $reductionType;

    /**
     * @var DecimalNumber
     */
    private $reduction;

    /**
     * @var DateTimeInterface
     */
    private $dateStart;

    /**
     * @var DateTimeInterface
     */
    private $dateEnd;

    /**
     * @var string|null
     */
    private $currencyIso;

    /**
     * @var bool
     */
    private $isTaxIncluded;

    /**
     * CatalogPriceRuleForListing constructor.
     *
     * @param int $catalogPriceRuleId
     * @param string $catalogPriceRuleName
     * @param int $fromQuantity
     * @param string $reductionType
     * @param DecimalNumber $reduction
     * @param bool $isTaxIncluded
     * @param DateTimeInterface $dateStart
     * @param DateTimeInterface $dateEnd
     * @param string|null $shopName
     * @param string|null $currencyName
     * @param string|null $countryName
     * @param string|null $groupName
     * @param string|null $currencyIso
     */
    public function __construct(
        int $catalogPriceRuleId,
        string $catalogPriceRuleName,
        int $fromQuantity,
        string $reductionType,
        DecimalNumber $reduction,
        bool $isTaxIncluded,
        DateTimeInterface $dateStart,
        DateTimeInterface $dateEnd,
        ?string $shopName,
        ?string $currencyName,
        ?string $countryName,
        ?string $groupName,
        ?string $currencyIso
    ) {
        $this->catalogPriceRuleId = $catalogPriceRuleId;
        $this->catalogPriceRuleName = $catalogPriceRuleName;
        $this->fromQuantity = $fromQuantity;
        $this->reductionType = $reductionType;
        $this->reduction = $reduction;
        $this->isTaxIncluded = $isTaxIncluded;
        $this->dateStart = $dateStart;
        $this->dateEnd = $dateEnd;
        $this->shopName = $shopName;
        $this->currencyName = $currencyName;
        $this->countryName = $countryName;
        $this->groupName = $groupName;
        $this->currencyIso = $currencyIso;
    }

    public function getCatalogPriceRuleId(): int
    {
        return $this->catalogPriceRuleId;
    }

    public function getCatalogPriceRuleName(): string
    {
        return $this->catalogPriceRuleName;
    }

    public function getFromQuantity(): int
    {
        return $this->fromQuantity;
    }

    public function getReductionType(): string
    {
        return $this->reductionType;
    }

    public function getReduction(): DecimalNumber
    {
        return $this->reduction;
    }

    public function getDateStart(): DateTimeInterface
    {
        return $this->dateStart;
    }

    public function getDateEnd(): DateTimeInterface
    {
        return $this->dateEnd;
    }

    public function getShopName(): ?string
    {
        return $this->shopName;
    }

    public function getCurrencyName(): ?string
    {
        return $this->currencyName;
    }

    public function getCountryName(): ?string
    {
        return $this->countryName;
    }

    public function getGroupName(): ?string
    {
        return $this->groupName;
    }

    public function getCurrencyIso(): ?string
    {
        return $this->currencyIso;
    }

    public function isTaxIncluded(): bool
    {
        return $this->isTaxIncluded;
    }
}

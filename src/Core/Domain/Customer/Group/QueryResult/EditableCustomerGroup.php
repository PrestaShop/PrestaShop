<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult;

use PrestaShop\Decimal\DecimalNumber;

class EditableCustomerGroup
{
    /**
     * @var int
     */
    private $id;

    /**
     * @var array<int, string>
     */
    private $localizedNames;

    /**
     * @var DecimalNumber
     */
    private $reduction;

    /**
     * @var bool
     */
    private $displayPriceTaxExcluded;

    /**
     * @var bool
     */
    private $showPrices;

    /**
     * @var array<int>
     */
    private $shopIds;

    /**
     * @var EditableCategoryReduction[]
     */
    private array $categoryReductions;

    /**
     * @var int[]|null
     */
    private ?array $authorizedModuleIds;

    /**
     * @param int $id
     * @param array<int, string> $localizedNames array of names indexed by language id
     * @param DecimalNumber $reduction
     * @param bool $displayPriceTaxExcluded
     * @param bool $showPrices
     * @param array<int> $shopIds
     * @param EditableCategoryReduction[] $categoryReductions
     * @param int[]|null $authorizedModuleIds null when they were not read for a shop of the group
     */
    public function __construct(
        int $id,
        array $localizedNames,
        DecimalNumber $reduction,
        bool $displayPriceTaxExcluded,
        bool $showPrices,
        array $shopIds,
        array $categoryReductions,
        ?array $authorizedModuleIds,
    ) {
        $this->id = $id;
        $this->localizedNames = $localizedNames;
        $this->reduction = $reduction;
        $this->displayPriceTaxExcluded = $displayPriceTaxExcluded;
        $this->showPrices = $showPrices;
        $this->shopIds = $shopIds;
        $this->categoryReductions = $categoryReductions;
        $this->authorizedModuleIds = $authorizedModuleIds;
    }

    /**
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return string[]
     */
    public function getLocalizedNames(): array
    {
        return $this->localizedNames;
    }

    /**
     * @return DecimalNumber
     */
    public function getReduction(): DecimalNumber
    {
        return $this->reduction;
    }

    /**
     * @return bool
     */
    public function displayPriceTaxExcluded(): bool
    {
        return $this->displayPriceTaxExcluded;
    }

    /**
     * @return bool
     */
    public function showPrices(): bool
    {
        return $this->showPrices;
    }

    /**
     * @return array<int>
     */
    public function getShopIds(): array
    {
        return $this->shopIds;
    }

    /**
     * @return EditableCategoryReduction[]
     */
    public function getCategoryReductions(): array
    {
        return $this->categoryReductions;
    }

    /**
     * Null means the modules are not readable here: no shop was given, or the group is not associated to it.
     * An empty array means no module is authorized.
     *
     * @return int[]|null
     */
    public function getAuthorizedModuleIds(): ?array
    {
        return $this->authorizedModuleIds;
    }
}

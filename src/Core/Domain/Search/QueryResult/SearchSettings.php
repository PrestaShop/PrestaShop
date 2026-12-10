<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Search\QueryResult;

/**
 * Settings of Shop Parameters > Search for a shop constraint.
 */
final class SearchSettings
{
    /**
     * @param array<int, string> $blacklistedWords Words separated by "|", indexed by language ID
     */
    public function __construct(
        private readonly bool $automaticIndexing,
        private readonly bool $searchWithinWord,
        private readonly bool $searchExactEndMatch,
        private readonly bool $fuzzySearch,
        private readonly int $fuzzyMaxWords,
        private readonly int $fuzzyMaxDifference,
        private readonly int $maxWordLength,
        private readonly int $minWordLength,
        private readonly array $blacklistedWords,
        private readonly int $productNameWeight,
        private readonly int $referenceWeight,
        private readonly int $shortDescriptionWeight,
        private readonly int $descriptionWeight,
        private readonly int $categoryWeight,
        private readonly int $brandWeight,
        private readonly int $tagsWeight,
        private readonly int $attributesWeight,
        private readonly int $featuresWeight,
    ) {
    }

    public function isAutomaticIndexing(): bool
    {
        return $this->automaticIndexing;
    }

    public function isSearchWithinWord(): bool
    {
        return $this->searchWithinWord;
    }

    public function isSearchExactEndMatch(): bool
    {
        return $this->searchExactEndMatch;
    }

    public function isFuzzySearch(): bool
    {
        return $this->fuzzySearch;
    }

    public function getFuzzyMaxWords(): int
    {
        return $this->fuzzyMaxWords;
    }

    public function getFuzzyMaxDifference(): int
    {
        return $this->fuzzyMaxDifference;
    }

    public function getMaxWordLength(): int
    {
        return $this->maxWordLength;
    }

    public function getMinWordLength(): int
    {
        return $this->minWordLength;
    }

    /**
     * @return array<int, string> Words separated by "|", indexed by language ID
     */
    public function getBlacklistedWords(): array
    {
        return $this->blacklistedWords;
    }

    public function getProductNameWeight(): int
    {
        return $this->productNameWeight;
    }

    public function getReferenceWeight(): int
    {
        return $this->referenceWeight;
    }

    public function getShortDescriptionWeight(): int
    {
        return $this->shortDescriptionWeight;
    }

    public function getDescriptionWeight(): int
    {
        return $this->descriptionWeight;
    }

    public function getCategoryWeight(): int
    {
        return $this->categoryWeight;
    }

    public function getBrandWeight(): int
    {
        return $this->brandWeight;
    }

    public function getTagsWeight(): int
    {
        return $this->tagsWeight;
    }

    public function getAttributesWeight(): int
    {
        return $this->attributesWeight;
    }

    public function getFeaturesWeight(): int
    {
        return $this->featuresWeight;
    }
}

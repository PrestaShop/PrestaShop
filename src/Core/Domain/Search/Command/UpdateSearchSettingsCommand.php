<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Domain\Search\Command;

use PrestaShop\PrestaShop\Core\ConstraintValidator\TypedRegexValidator;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchSettingsConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Updates the settings of Shop Parameters > Search for a shop constraint: only the settings set are updated, the
 * others keep their value (and a shop keeps following the all shops value of the settings it does not override).
 */
final class UpdateSearchSettingsCommand
{
    /**
     * The characters refused by the generic name validation, as the back office form does.
     */
    private const BLACKLISTED_WORDS_PATTERN = '/^[^' . TypedRegexValidator::GENERIC_NAME_CHARS . ']*$/u';

    private ?bool $automaticIndexing = null;

    private ?bool $searchWithinWord = null;

    private ?bool $searchExactEndMatch = null;

    private ?bool $fuzzySearch = null;

    private ?int $fuzzyMaxWords = null;

    private ?int $fuzzyMaxDifference = null;

    private ?int $maxWordLength = null;

    private ?int $minWordLength = null;

    /**
     * @var array<int, string>|null
     */
    private ?array $blacklistedWords = null;

    private ?int $productNameWeight = null;

    private ?int $referenceWeight = null;

    private ?int $shortDescriptionWeight = null;

    private ?int $descriptionWeight = null;

    private ?int $categoryWeight = null;

    private ?int $brandWeight = null;

    private ?int $tagsWeight = null;

    private ?int $attributesWeight = null;

    private ?int $featuresWeight = null;

    public function __construct(
        private readonly ShopConstraint $shopConstraint,
    ) {
    }

    public function getShopConstraint(): ShopConstraint
    {
        return $this->shopConstraint;
    }

    public function isAutomaticIndexing(): ?bool
    {
        return $this->automaticIndexing;
    }

    public function setAutomaticIndexing(bool $automaticIndexing): self
    {
        $this->automaticIndexing = $automaticIndexing;

        return $this;
    }

    public function isSearchWithinWord(): ?bool
    {
        return $this->searchWithinWord;
    }

    public function setSearchWithinWord(bool $searchWithinWord): self
    {
        $this->searchWithinWord = $searchWithinWord;

        return $this;
    }

    public function isSearchExactEndMatch(): ?bool
    {
        return $this->searchExactEndMatch;
    }

    public function setSearchExactEndMatch(bool $searchExactEndMatch): self
    {
        $this->searchExactEndMatch = $searchExactEndMatch;

        return $this;
    }

    public function isFuzzySearch(): ?bool
    {
        return $this->fuzzySearch;
    }

    public function setFuzzySearch(bool $fuzzySearch): self
    {
        $this->fuzzySearch = $fuzzySearch;

        return $this;
    }

    public function getFuzzyMaxWords(): ?int
    {
        return $this->fuzzyMaxWords;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setFuzzyMaxWords(int $fuzzyMaxWords): self
    {
        $this->assertPositiveOrZero($fuzzyMaxWords, 'fuzzyMaxWords', SearchSettingsConstraintException::INVALID_FUZZY_MAX_WORDS);
        $this->fuzzyMaxWords = $fuzzyMaxWords;

        return $this;
    }

    public function getFuzzyMaxDifference(): ?int
    {
        return $this->fuzzyMaxDifference;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setFuzzyMaxDifference(int $fuzzyMaxDifference): self
    {
        $this->assertPositiveOrZero($fuzzyMaxDifference, 'fuzzyMaxDifference', SearchSettingsConstraintException::INVALID_FUZZY_MAX_DIFFERENCE);
        $this->fuzzyMaxDifference = $fuzzyMaxDifference;

        return $this;
    }

    public function getMaxWordLength(): ?int
    {
        return $this->maxWordLength;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setMaxWordLength(int $maxWordLength): self
    {
        $this->assertPositiveOrZero($maxWordLength, 'maxWordLength', SearchSettingsConstraintException::INVALID_MAX_WORD_LENGTH);
        $this->maxWordLength = $maxWordLength;

        return $this;
    }

    public function getMinWordLength(): ?int
    {
        return $this->minWordLength;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setMinWordLength(int $minWordLength): self
    {
        $this->assertPositiveOrZero($minWordLength, 'minWordLength', SearchSettingsConstraintException::INVALID_MIN_WORD_LENGTH);
        $this->minWordLength = $minWordLength;

        return $this;
    }

    /**
     * @return array<int, string>|null Words separated by "|", indexed by language ID
     */
    public function getBlacklistedWords(): ?array
    {
        return $this->blacklistedWords;
    }

    /**
     * Only the languages given are updated.
     *
     * @param array<int, string> $blacklistedWords Words separated by "|", indexed by language ID
     *
     * @throws SearchSettingsConstraintException
     */
    public function setBlacklistedWords(array $blacklistedWords): self
    {
        foreach ($blacklistedWords as $languageId => $words) {
            if (!is_int($languageId) || !is_string($words) || !preg_match(self::BLACKLISTED_WORDS_PATTERN, $words)) {
                throw new SearchSettingsConstraintException(
                    sprintf('Invalid blacklisted words for language %s, these characters are not allowed: %s', $languageId, TypedRegexValidator::GENERIC_NAME_CHARS),
                    SearchSettingsConstraintException::INVALID_BLACKLISTED_WORDS
                );
            }
        }
        $this->blacklistedWords = $blacklistedWords;

        return $this;
    }

    public function getProductNameWeight(): ?int
    {
        return $this->productNameWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setProductNameWeight(int $productNameWeight): self
    {
        $this->assertPositiveOrZero($productNameWeight, 'productNameWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->productNameWeight = $productNameWeight;

        return $this;
    }

    public function getReferenceWeight(): ?int
    {
        return $this->referenceWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setReferenceWeight(int $referenceWeight): self
    {
        $this->assertPositiveOrZero($referenceWeight, 'referenceWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->referenceWeight = $referenceWeight;

        return $this;
    }

    public function getShortDescriptionWeight(): ?int
    {
        return $this->shortDescriptionWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setShortDescriptionWeight(int $shortDescriptionWeight): self
    {
        $this->assertPositiveOrZero($shortDescriptionWeight, 'shortDescriptionWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->shortDescriptionWeight = $shortDescriptionWeight;

        return $this;
    }

    public function getDescriptionWeight(): ?int
    {
        return $this->descriptionWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setDescriptionWeight(int $descriptionWeight): self
    {
        $this->assertPositiveOrZero($descriptionWeight, 'descriptionWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->descriptionWeight = $descriptionWeight;

        return $this;
    }

    public function getCategoryWeight(): ?int
    {
        return $this->categoryWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setCategoryWeight(int $categoryWeight): self
    {
        $this->assertPositiveOrZero($categoryWeight, 'categoryWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->categoryWeight = $categoryWeight;

        return $this;
    }

    public function getBrandWeight(): ?int
    {
        return $this->brandWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setBrandWeight(int $brandWeight): self
    {
        $this->assertPositiveOrZero($brandWeight, 'brandWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->brandWeight = $brandWeight;

        return $this;
    }

    public function getTagsWeight(): ?int
    {
        return $this->tagsWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setTagsWeight(int $tagsWeight): self
    {
        $this->assertPositiveOrZero($tagsWeight, 'tagsWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->tagsWeight = $tagsWeight;

        return $this;
    }

    public function getAttributesWeight(): ?int
    {
        return $this->attributesWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setAttributesWeight(int $attributesWeight): self
    {
        $this->assertPositiveOrZero($attributesWeight, 'attributesWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->attributesWeight = $attributesWeight;

        return $this;
    }

    public function getFeaturesWeight(): ?int
    {
        return $this->featuresWeight;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    public function setFeaturesWeight(int $featuresWeight): self
    {
        $this->assertPositiveOrZero($featuresWeight, 'featuresWeight', SearchSettingsConstraintException::INVALID_WEIGHT);
        $this->featuresWeight = $featuresWeight;

        return $this;
    }

    /**
     * @throws SearchSettingsConstraintException
     */
    private function assertPositiveOrZero(int $value, string $field, int $errorCode): void
    {
        if ($value < 0) {
            throw new SearchSettingsConstraintException(sprintf('Invalid %s %d, it must be positive or zero', $field, $value), $errorCode);
        }
    }
}

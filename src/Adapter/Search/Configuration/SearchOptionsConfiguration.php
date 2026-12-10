<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\Configuration;

use Exception;
use PrestaShop\PrestaShop\Core\Configuration\AbstractMultistoreConfiguration;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SearchOptionsConfiguration extends AbstractMultistoreConfiguration
{
    /**
     * @var array<int, string>
     */
    private const CONFIGURATION_FIELDS = [
        'search_within_word',
        'search_exact_end_match',
        'fuzzy_search',
        'fuzzy_max_words',
        'fuzzy_max_difference',
        'max_word_length',
        'min_word_length',
        'blacklisted_words',
    ];

    /**
     * @var array<string, string> Maps the form fields to their configuration keys, shared with the search settings handlers
     */
    public const FIELD_TO_KEY = [
        'search_within_word' => 'PS_SEARCH_START',
        'search_exact_end_match' => 'PS_SEARCH_END',
        'fuzzy_search' => 'PS_SEARCH_FUZZY',
        'fuzzy_max_words' => 'PS_SEARCH_FUZZY_MAX_LOOP',
        'fuzzy_max_difference' => 'PS_SEARCH_FUZZY_MAX_DIFFERENCE',
        'max_word_length' => 'PS_SEARCH_MAX_WORD_LENGTH',
        'min_word_length' => 'PS_SEARCH_MINWORDLEN',
        'blacklisted_words' => 'PS_SEARCH_BLACKLIST',
    ];

    /**
     * @return array<string, mixed>
     */
    public function getConfiguration(): array
    {
        $shopConstraint = $this->getShopConstraint();

        return [
            'search_within_word' => (bool) $this->configuration->get(self::FIELD_TO_KEY['search_within_word'], false, $shopConstraint),
            'search_exact_end_match' => (bool) $this->configuration->get(self::FIELD_TO_KEY['search_exact_end_match'], false, $shopConstraint),
            'fuzzy_search' => (bool) $this->configuration->get(self::FIELD_TO_KEY['fuzzy_search'], false, $shopConstraint),
            'fuzzy_max_words' => (int) $this->configuration->get(self::FIELD_TO_KEY['fuzzy_max_words'], 0, $shopConstraint),
            'fuzzy_max_difference' => (int) $this->configuration->get(self::FIELD_TO_KEY['fuzzy_max_difference'], 0, $shopConstraint),
            'max_word_length' => (int) $this->configuration->get(self::FIELD_TO_KEY['max_word_length'], 0, $shopConstraint),
            'min_word_length' => (int) $this->configuration->get(self::FIELD_TO_KEY['min_word_length'], 0, $shopConstraint),
            'blacklisted_words' => $this->configuration->get(self::FIELD_TO_KEY['blacklisted_words'], null, $shopConstraint),
        ];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     *
     * @throws Exception
     */
    public function updateConfiguration(array $config): array
    {
        if ($this->validateConfiguration($config)) {
            $shopConstraint = $this->getShopConstraint();

            $this->updateConfigurationValue(self::FIELD_TO_KEY['search_within_word'], 'search_within_word', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['search_exact_end_match'], 'search_exact_end_match', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['fuzzy_search'], 'fuzzy_search', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['fuzzy_max_words'], 'fuzzy_max_words', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['fuzzy_max_difference'], 'fuzzy_max_difference', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['max_word_length'], 'max_word_length', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['min_word_length'], 'min_word_length', $config, $shopConstraint);
            $this->updateConfigurationValue(self::FIELD_TO_KEY['blacklisted_words'], 'blacklisted_words', $config, $shopConstraint);
        }

        return [];
    }

    protected function buildResolver(): OptionsResolver
    {
        return (new OptionsResolver())
            ->setDefined(self::CONFIGURATION_FIELDS)
            ->setAllowedTypes('search_within_word', 'bool')
            ->setAllowedTypes('search_exact_end_match', 'bool')
            ->setAllowedTypes('fuzzy_search', 'bool')
            ->setAllowedTypes('fuzzy_max_words', ['null', 'int'])
            ->setAllowedTypes('fuzzy_max_difference', ['null', 'int'])
            ->setAllowedTypes('max_word_length', 'int')
            ->setAllowedTypes('min_word_length', ['null', 'int'])
            ->setAllowedTypes('blacklisted_words', 'array');
    }
}

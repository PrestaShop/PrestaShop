<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\QueryHandler;

use PrestaShop\PrestaShop\Adapter\Search\Configuration\IndexationConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Configuration\SearchOptionsConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Configuration\WeightConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Validate\SearchSettingsValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Search\Query\GetSearchSettings;
use PrestaShop\PrestaShop\Core\Domain\Search\QueryHandler\GetSearchSettingsHandlerInterface;
use PrestaShop\PrestaShop\Core\Domain\Search\QueryResult\SearchSettings;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;

/**
 * Reads the settings of Shop Parameters > Search with the configuration keys of the back office: a shop or a shop group
 * gets its own value when it overrides a setting, the value of its parent otherwise.
 */
#[AsQueryHandler]
final class GetSearchSettingsHandler implements GetSearchSettingsHandlerInterface
{
    public function __construct(
        private readonly ShopConfigurationInterface $configuration,
        private readonly SearchSettingsValidator $searchSettingsValidator,
    ) {
    }

    public function handle(GetSearchSettings $query): SearchSettings
    {
        $shopConstraint = $query->getShopConstraint();
        $this->searchSettingsValidator->assertShopConstraintIsSupported($shopConstraint);

        $options = SearchOptionsConfiguration::FIELD_TO_KEY;
        $weights = WeightConfiguration::FIELD_TO_KEY;
        $blacklistedWords = $this->configuration->get($options['blacklisted_words'], [], $shopConstraint);

        return new SearchSettings(
            $this->getBool(IndexationConfiguration::FIELD_TO_KEY['indexing'], $shopConstraint),
            $this->getBool($options['search_within_word'], $shopConstraint),
            $this->getBool($options['search_exact_end_match'], $shopConstraint),
            $this->getBool($options['fuzzy_search'], $shopConstraint),
            $this->getInt($options['fuzzy_max_words'], $shopConstraint),
            $this->getInt($options['fuzzy_max_difference'], $shopConstraint),
            $this->getInt($options['max_word_length'], $shopConstraint),
            $this->getInt($options['min_word_length'], $shopConstraint),
            array_map('strval', is_array($blacklistedWords) ? $blacklistedWords : []),
            $this->getInt($weights['product_name_weight'], $shopConstraint),
            $this->getInt($weights['reference_weight'], $shopConstraint),
            $this->getInt($weights['short_description_weight'], $shopConstraint),
            $this->getInt($weights['description_weight'], $shopConstraint),
            $this->getInt($weights['category_weight'], $shopConstraint),
            $this->getInt($weights['brand_weight'], $shopConstraint),
            $this->getInt($weights['tags_weight'], $shopConstraint),
            $this->getInt($weights['attributes_weight'], $shopConstraint),
            $this->getInt($weights['features_weight'], $shopConstraint),
        );
    }

    private function getBool(string $key, ShopConstraint $shopConstraint): bool
    {
        return (bool) $this->configuration->get($key, false, $shopConstraint);
    }

    private function getInt(string $key, ShopConstraint $shopConstraint): int
    {
        return (int) $this->configuration->get($key, 0, $shopConstraint);
    }
}

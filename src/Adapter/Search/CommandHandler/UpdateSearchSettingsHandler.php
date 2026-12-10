<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Adapter\Search\CommandHandler;

use PrestaShop\PrestaShop\Adapter\Search\Configuration\IndexationConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Configuration\SearchOptionsConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Configuration\WeightConfiguration;
use PrestaShop\PrestaShop\Adapter\Search\Validate\SearchSettingsValidator;
use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;
use PrestaShop\PrestaShop\Core\Domain\Configuration\ShopConfigurationInterface;
use PrestaShop\PrestaShop\Core\Domain\Search\Command\UpdateSearchSettingsCommand;
use PrestaShop\PrestaShop\Core\Domain\Search\CommandHandler\UpdateSearchSettingsHandlerInterface;

/**
 * Writes the settings of Shop Parameters > Search set in the command, with the configuration keys of the back office,
 * for the shop constraint of the command: the settings not set keep their value, so a shop keeps following the all
 * shops value of the settings it does not override.
 */
#[AsCommandHandler]
final class UpdateSearchSettingsHandler implements UpdateSearchSettingsHandlerInterface
{
    public function __construct(
        private readonly ShopConfigurationInterface $configuration,
        private readonly SearchSettingsValidator $searchSettingsValidator,
    ) {
    }

    public function handle(UpdateSearchSettingsCommand $command): void
    {
        $shopConstraint = $command->getShopConstraint();
        $this->searchSettingsValidator->assertShopConstraintIsSupported($shopConstraint);

        $options = SearchOptionsConfiguration::FIELD_TO_KEY;
        $weights = WeightConfiguration::FIELD_TO_KEY;
        $values = [
            IndexationConfiguration::FIELD_TO_KEY['indexing'] => $command->isAutomaticIndexing(),
            $options['search_within_word'] => $command->isSearchWithinWord(),
            $options['search_exact_end_match'] => $command->isSearchExactEndMatch(),
            $options['fuzzy_search'] => $command->isFuzzySearch(),
            $options['fuzzy_max_words'] => $command->getFuzzyMaxWords(),
            $options['fuzzy_max_difference'] => $command->getFuzzyMaxDifference(),
            $options['max_word_length'] => $command->getMaxWordLength(),
            $options['min_word_length'] => $command->getMinWordLength(),
            // Only the languages set are updated
            $options['blacklisted_words'] => $command->getBlacklistedWords(),
            $weights['product_name_weight'] => $command->getProductNameWeight(),
            $weights['reference_weight'] => $command->getReferenceWeight(),
            $weights['short_description_weight'] => $command->getShortDescriptionWeight(),
            $weights['description_weight'] => $command->getDescriptionWeight(),
            $weights['category_weight'] => $command->getCategoryWeight(),
            $weights['brand_weight'] => $command->getBrandWeight(),
            $weights['tags_weight'] => $command->getTagsWeight(),
            $weights['attributes_weight'] => $command->getAttributesWeight(),
            $weights['features_weight'] => $command->getFeaturesWeight(),
        ];

        foreach ($values as $key => $value) {
            if (null === $value) {
                continue;
            }
            $this->configuration->set($key, is_bool($value) ? (int) $value : $value, $shopConstraint);
        }
    }
}

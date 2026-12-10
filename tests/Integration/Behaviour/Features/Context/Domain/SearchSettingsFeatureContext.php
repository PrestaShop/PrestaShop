<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Language;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Search\Command\UpdateSearchSettingsCommand;
use PrestaShop\PrestaShop\Core\Domain\Search\Exception\SearchSettingsConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Search\Query\GetSearchSettings;
use PrestaShop\PrestaShop\Core\Domain\Search\QueryResult\SearchSettings;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\InvalidShopConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Shop\Exception\ShopNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopCollection;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use RuntimeException;

/**
 * Reads and updates the settings of Shop Parameters > Search through GetSearchSettings and UpdateSearchSettingsCommand.
 */
class SearchSettingsFeatureContext extends AbstractDomainFeatureContext
{
    private const NON_EXISTENT_SHOP_ID = 999;

    private const BOOLEAN_SETTINGS = ['automaticIndexing', 'searchWithinWord', 'searchExactEndMatch', 'fuzzySearch'];

    /**
     * @When I update the search settings in all shops context with the following values:
     */
    public function updateForAllShops(TableNode $table): void
    {
        $this->updateSettings(ShopConstraint::allShops(), $table->getRowsHash());
    }

    /**
     * @When I update the search settings for shop :shopReference with the following values:
     */
    public function updateForShop(string $shopReference, TableNode $table): void
    {
        $this->updateSettings(ShopConstraint::shop($this->referenceToId($shopReference)), $table->getRowsHash());
    }

    /**
     * @When I update the search settings for shop group :shopGroupReference with the following values:
     */
    public function updateForShopGroup(string $shopGroupReference, TableNode $table): void
    {
        $this->updateSettings(ShopConstraint::shopGroup($this->referenceToId($shopGroupReference)), $table->getRowsHash());
    }

    /**
     * @When I update the search settings for shops :shopReferences with the following values:
     */
    public function updateForShops(string $shopReferences, TableNode $table): void
    {
        $shopIds = array_map(fn (string $reference): int => $this->referenceToId(trim($reference)), explode(',', $shopReferences));
        $this->updateSettings(ShopCollection::shops($shopIds), $table->getRowsHash());
    }

    /**
     * @When I update the search settings for a non-existent shop with the following values:
     */
    public function updateForNonExistentShop(TableNode $table): void
    {
        $this->updateSettings(ShopConstraint::shop(self::NON_EXISTENT_SHOP_ID), $table->getRowsHash());
    }

    /**
     * @Then the search settings in all shops context should be:
     */
    public function assertForAllShops(TableNode $table): void
    {
        $this->assertSettings(ShopConstraint::allShops(), $table->getRowsHash());
    }

    /**
     * @Then the search settings for shop :shopReference should be:
     */
    public function assertForShop(string $shopReference, TableNode $table): void
    {
        $this->assertSettings(ShopConstraint::shop($this->referenceToId($shopReference)), $table->getRowsHash());
    }

    /**
     * @Then the search settings for shop group :shopGroupReference should be:
     */
    public function assertForShopGroup(string $shopGroupReference, TableNode $table): void
    {
        $this->assertSettings(ShopConstraint::shopGroup($this->referenceToId($shopGroupReference)), $table->getRowsHash());
    }

    /**
     * @When I read the search settings for a non-existent shop
     */
    public function readForNonExistentShop(): void
    {
        try {
            $this->getQueryBus()->handle(new GetSearchSettings(ShopConstraint::shop(self::NON_EXISTENT_SHOP_ID)));
        } catch (ShopNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get an error that the search setting is invalid because of :errorCode
     */
    public function assertConstraintError(string $errorCode): void
    {
        $this->assertLastErrorIs(
            SearchSettingsConstraintException::class,
            constant(SearchSettingsConstraintException::class . '::' . $errorCode)
        );
    }

    /**
     * @Then I should get an error that the search settings do not support a list of shops
     */
    public function assertShopListError(): void
    {
        $this->assertLastErrorIs(InvalidShopConstraintException::class);
    }

    /**
     * @Then I should get an error that the shop of the search settings does not exist
     */
    public function assertShopNotFoundError(): void
    {
        $this->assertLastErrorIs(ShopNotFoundException::class);
    }

    /**
     * @param array<string, string> $values Setting name (blacklistedWords[locale] for the blacklist) => value
     */
    private function updateSettings(ShopConstraint $shopConstraint, array $values): void
    {
        try {
            $command = new UpdateSearchSettingsCommand($shopConstraint);
            $blacklistedWords = [];
            foreach ($values as $setting => $value) {
                if (preg_match('/^blacklistedWords\[(.+)\]$/', $setting, $matches)) {
                    $blacklistedWords[$this->getLanguageId($matches[1])] = $value;
                    continue;
                }
                $command->{'set' . ucfirst($setting)}(in_array($setting, self::BOOLEAN_SETTINGS, true) ? $value === 'true' : (int) $value);
            }
            if (!empty($blacklistedWords)) {
                $command->setBlacklistedWords($blacklistedWords);
            }
            $this->getCommandBus()->handle($command);
        } catch (SearchSettingsConstraintException|InvalidShopConstraintException|ShopNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @param array<string, string> $expectedValues Setting name (blacklistedWords[locale] for the blacklist) => value
     */
    private function assertSettings(ShopConstraint $shopConstraint, array $expectedValues): void
    {
        /** @var SearchSettings $settings */
        $settings = $this->getQueryBus()->handle(new GetSearchSettings($shopConstraint));
        foreach ($expectedValues as $setting => $expectedValue) {
            if (preg_match('/^blacklistedWords\[(.+)\]$/', $setting, $matches)) {
                Assert::assertSame($expectedValue, $settings->getBlacklistedWords()[$this->getLanguageId($matches[1])] ?? null, $setting);
                continue;
            }
            if (in_array($setting, self::BOOLEAN_SETTINGS, true)) {
                Assert::assertSame($expectedValue === 'true', $settings->{'is' . ucfirst($setting)}(), $setting);
                continue;
            }
            Assert::assertSame((int) $expectedValue, $settings->{'get' . ucfirst($setting)}(), $setting);
        }
    }

    private function getLanguageId(string $locale): int
    {
        $languageId = (int) Language::getIdByLocale($locale, true);
        if (!$languageId) {
            throw new RuntimeException(sprintf('Language with locale "%s" does not exist', $locale));
        }

        return $languageId;
    }
}

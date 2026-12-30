<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Exception;
use Meta;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\Meta\Command\AddMetaCommand;
use PrestaShop\PrestaShop\Core\Domain\Meta\Command\EditMetaCommand;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\MetaConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Meta\Exception\MetaNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Meta\Query\GetMetaForEditing;
use PrestaShop\PrestaShop\Core\Domain\Meta\Query\GetPagesForLayoutCustomization;
use PrestaShop\PrestaShop\Core\Domain\Meta\QueryResult\EditableMeta;
use PrestaShop\PrestaShop\Core\Domain\Meta\QueryResult\LayoutCustomizationPage;
use PrestaShop\PrestaShop\Core\Domain\Meta\ValueObject\MetaId;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\SharedStorage;
use Tests\Integration\Behaviour\Features\Context\Util\DataTransfer;

class MetaFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @When /^I add meta "([^"]*)" with specified properties$/
     */
    public function addMetaWithSpecifiedProperties($reference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $data = $this->getWithDefaultLanguage($data);

        $command = new AddMetaCommand($data['pageName']);
        $command = DataTransfer::transferAttributesFromArrayToObject($data, $command);

        try {
            /** @var MetaId $metaId */
            $metaId = $this->getCommandBus()->handle($command);

            SharedStorage::getStorage()->set($reference, new Meta($metaId->getValue()));
        } catch (Exception $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @When /^I get meta "([^"]*)" with specified properties$/
     */
    public function getMetaWithSpecifiedProperties($reference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $queryCommand = new GetMetaForEditing((int) $data['metaId']);

        try {
            /** @var EditableMeta $editableMeta */
            $editableMeta = $this->getQueryBus()->handle($queryCommand);

            SharedStorage::getStorage()->set("editable_{$reference}", $editableMeta);
        } catch (Exception $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @When /^I update meta "([^"]*)" with specified properties$/
     */
    public function updateMetaWithSpecifiedProperties($reference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $data = $this->getWithDefaultLanguage($data);

        $command = new EditMetaCommand((int) $data['metaId']);
        $command = DataTransfer::transferAttributesFromArrayToObject($data, $command);

        try {
            $this->getCommandBus()->handle($command);

            SharedStorage::getStorage()->set($reference, new Meta((int) $data['metaId']));
        } catch (Exception $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @When I edit meta :reference with following localized properties:
     */
    public function editMetaWithLocalizedProperties(string $reference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new EditMetaCommand((int) SharedStorage::getStorage()->get($reference)->id);

        if (isset($data['title'])) {
            $command->setLocalisedPageTitles($data['title']);
        }
        if (isset($data['description'])) {
            $command->setLocalisedMetaDescriptions($data['description']);
        }
        if (isset($data['url rewrite'])) {
            $command->setLocalisedRewriteUrls($data['url rewrite']);
        }

        $this->getCommandBus()->handle($command);
    }

    /**
     * @Then meta :reference should have following localized properties:
     */
    public function assertMetaLocalizedProperties(string $reference, TableNode $table): void
    {
        /** @var EditableMeta $editableMeta */
        $editableMeta = $this->getQueryBus()->handle(
            new GetMetaForEditing((int) SharedStorage::getStorage()->get($reference)->id)
        );
        $actualValues = [
            'title' => $editableMeta->getLocalisedPageTitles(),
            'description' => $editableMeta->getLocalisedMetaDescriptions(),
            'url rewrite' => $editableMeta->getLocalisedUrlRewrites(),
        ];

        foreach ($this->localizeByRows($table) as $field => $localizedValues) {
            foreach ($localizedValues as $langId => $expectedValue) {
                Assert::assertSame($expectedValue, $actualValues[$field][$langId] ?? null, sprintf('Unexpected %s for language %d', $field, $langId));
            }
        }
    }

    /**
     * @When /^I add meta "([^"]*)" with specified properties without default language$/
     */
    public function addMetaWithSpecifiedPropertiesWithoutDefaultLanguage($reference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $data = $this->getWithDefaultLanguage($data);

        $command = (new AddMetaCommand($data['pageName']))
            ->setLocalisedRewriteUrls([0 => $data['localisedRewriteUrls']])
        ;

        try {
            $this->getCommandBus()->handle($command);
        } catch (Exception $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @When /^I update meta "([^"]*)" with specified properties without default language$/
     */
    public function updateMetaWithSpecifiedPropertiesWithoutDefaultLanguage($reference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $data = $this->getWithDefaultLanguage($data);

        $command = (new EditMetaCommand((int) $data['metaId']))
            ->setLocalisedRewriteUrls([0 => $data['localisedRewriteUrls']])
        ;

        try {
            $this->getCommandBus()->handle($command);
        } catch (Exception $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @param array $data
     *
     * @return array
     */
    private function getWithDefaultLanguage(array $data)
    {
        $defaultLanguageId = SharedStorage::getStorage()->get('default_language_id');

        $languageFields = [
            'localisedPageTitles',
            'localisedPageTitle',
            'localisedMetaDescriptions',
            'localisedMetaDescription',
            'localisedRewriteUrls',
        ];

        foreach ($data as $key => $item) {
            if (!in_array($key, $languageFields, true)) {
                continue;
            }

            $data[$key] = [
                $defaultLanguageId => $item,
            ];
        }

        return $data;
    }

    /**
     * @Then /^I get pages for customization layout$/
     */
    public function getPagesForCustomizationLayout()
    {
        /** @var LayoutCustomizationPage[] $layoutCustomizationPages */
        $layoutCustomizationPages = $this->getQueryBus()->handle(
            new GetPagesForLayoutCustomization()
        );

        SharedStorage::getStorage()->set('meta_customization_pages', $layoutCustomizationPages);
    }

    /**
     * @Then /^meta "([^"]*)" editable form field "([^"]*)" should be equal to "([^"]*)"$/
     */
    public function assertMetaEditableFormFieldShouldBeEqualTo($reference, $field, $value)
    {
        /** @var EditableMeta $editableMeta */
        $editableMeta = SharedStorage::getStorage()->get("editable_{$reference}");
        $defaultLanguageId = SharedStorage::getStorage()->get('default_language_id');
        $actualValue = null;

        switch ($field) {
            case 'page':
                $actualValue = $editableMeta->getPageName()->getValue();

                break;
            case 'title':
                $actualValue = $editableMeta->getLocalisedPageTitles()[$defaultLanguageId];

                break;
            case 'description':
                $actualValue = $editableMeta->getLocalisedMetaDescriptions()[$defaultLanguageId];

                break;
            case 'url_rewrite':
                $actualValue = $editableMeta->getLocalisedUrlRewrites()[$defaultLanguageId];

                break;
        }

        if ($actualValue !== $value) {
            throw new RuntimeException(sprintf('For given field "%s" expected value "%s" did not matched given value "%s"', $field, $value, $actualValue));
        }
    }

    /**
     * @Then /^I should get error that url rewrite value is incorrect$/
     */
    public function assertItShouldGetErrorThatDefaultLanguageIsMissingForUrlRewrite()
    {
        $this->assertLastErrorIs(MetaConstraintException::class, MetaConstraintException::INVALID_URL_REWRITE);
    }

    /**
     * @Then /^I should get error that page name value is incorrect$/
     */
    public function assertItShouldGetErrorThatPageNameValueIsIncorrect()
    {
        $this->assertLastErrorIs(MetaConstraintException::class, MetaConstraintException::INVALID_PAGE_NAME);
    }

    /**
     * @Then /^I should get error that meta entity is not found$/
     */
    public function assertItShouldGetErrorThatMetaEntityIsNotFound()
    {
        $this->assertLastErrorIs(MetaNotFoundException::class);
    }

    /**
     * @Then /^page "([^"]*)" should exist in customization layout pages$/
     */
    public function assertPageShouldExistInCustomizationLayoutPages($pageName)
    {
        /** @var LayoutCustomizationPage[] $layoutCustomizationPages */
        $layoutCustomizationPages = SharedStorage::getStorage()->get('meta_customization_pages');

        $pageNames = array_map(
            static function (LayoutCustomizationPage $item) { return $item->getPage(); },
            $layoutCustomizationPages)
        ;

        if (!in_array($pageName, $pageNames, true)) {
            throw new RuntimeException(sprintf('Page name "%s" not found in available customization layout pages "%s"', $pageName, var_export($pageNames, true)));
        }
    }
}

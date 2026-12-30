<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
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

class MetaFeatureContext extends AbstractDomainFeatureContext
{
    private const NON_EXISTING_META_ID = 9999;

    /**
     * @When I add meta :reference with following properties:
     */
    public function addMetaWithProperties(string $reference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new AddMetaCommand($data['page name']);

        if (isset($data['title'])) {
            $command->setLocalisedPageTitle($data['title']);
        }
        if (isset($data['description'])) {
            $command->setLocalisedMetaDescription($data['description']);
        }
        if (isset($data['url rewrite'])) {
            $command->setLocalisedRewriteUrls($data['url rewrite']);
        }

        try {
            /** @var MetaId $metaId */
            $metaId = $this->getCommandBus()->handle($command);
            SharedStorage::getStorage()->set($reference, $metaId->getValue());
        } catch (MetaConstraintException $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @Given meta :reference for page :pageName exists
     */
    public function referenceMetaOfPage(string $reference, string $pageName): void
    {
        $meta = Meta::getMetaByPage($pageName, $this->getDefaultLangId());
        if (empty($meta['id_meta'])) {
            throw new RuntimeException(sprintf('No meta found for page "%s"', $pageName));
        }

        SharedStorage::getStorage()->set($reference, (int) $meta['id_meta']);
    }

    /**
     * @Given meta :reference does not exist
     */
    public function referenceNonExistingMeta(string $reference): void
    {
        SharedStorage::getStorage()->set($reference, self::NON_EXISTING_META_ID);
    }

    /**
     * @When I edit meta :reference with following properties:
     */
    public function editMetaWithProperties(string $reference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new EditMetaCommand($this->referenceToId($reference));

        if (isset($data['page name'])) {
            $command->setPageName($data['page name']);
        }
        if (isset($data['title'])) {
            $command->setLocalisedPageTitles($data['title']);
        }
        if (isset($data['description'])) {
            $command->setLocalisedMetaDescriptions($data['description']);
        }
        if (isset($data['url rewrite'])) {
            $command->setLocalisedRewriteUrls($data['url rewrite']);
        }

        try {
            $this->getCommandBus()->handle($command);
        } catch (MetaConstraintException|MetaNotFoundException $exception) {
            $this->setLastException($exception);
        }
    }

    /**
     * @Then meta :reference should have following properties:
     */
    public function assertMetaProperties(string $reference, TableNode $table): void
    {
        /** @var EditableMeta $editableMeta */
        $editableMeta = $this->getQueryBus()->handle(new GetMetaForEditing($this->referenceToId($reference)));
        $data = $this->localizeByRows($table);

        if (isset($data['page name'])) {
            Assert::assertSame($data['page name'], $editableMeta->getPageName()->getValue(), 'Unexpected page name');
            unset($data['page name']);
        }

        $actualValues = [
            'title' => $editableMeta->getLocalisedPageTitles(),
            'description' => $editableMeta->getLocalisedMetaDescriptions(),
            'url rewrite' => $editableMeta->getLocalisedUrlRewrites(),
        ];

        foreach ($data as $field => $localizedValues) {
            foreach ($localizedValues as $langId => $expectedValue) {
                Assert::assertSame($expectedValue, $actualValues[$field][$langId] ?? null, sprintf('Unexpected %s for language %d', $field, $langId));
            }
        }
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

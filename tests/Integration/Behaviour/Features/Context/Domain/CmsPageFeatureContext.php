<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use CMS;
use Exception;
use PHPUnit\Framework\Assert;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\AddCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\BulkDeleteCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\BulkDisableCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\BulkEnableCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\DeleteCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\EditCmsPageCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Command\ToggleCmsPageStatusCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Exception\CmsPageNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\Query\GetCmsPageForEditing;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\QueryResult\EditableCmsPage;
use PrestaShop\PrestaShop\Core\Domain\CmsPage\ValueObject\CmsPageId;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\AddCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Command\EditCmsPageCategoryCommand;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Exception\CmsPageCategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\Query\GetCmsPageCategoryForEditing;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\QueryResult\EditableCmsPageCategory;
use PrestaShop\PrestaShop\Core\Domain\CmsPageCategory\ValueObject\CmsPageCategoryId;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\SharedStorage;
use Tests\Integration\Behaviour\Features\Context\Util\NoExceptionAlthoughExpectedException;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;

class CmsPageFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * "When" steps perform actions, and some of them store the latest exception
     * in this variable so that "Then" action can check it
     *
     * @var mixed
     */
    private $latestException;

    /**
     * @When I add new CMS page :cmsPageReference with following properties:
     */
    public function createCmsPage($cmsPageReference, TableNode $node)
    {
        $data = $node->getRowsHash();
        $this->createCmsPageUsingCommand($cmsPageReference, $data);
    }

    /**
     * @When I create CMS page :cmsPageReference with cms category id :id
     */
    public function createCmsPageWithProvidedCategoryId($cmsPageReference, $id)
    {
        $data = $this->getValidDataForCmsPageCreation();
        $data['id_cms_category'] = (int) $id;

        try {
            $this->createCmsPageUsingCommand($cmsPageReference, $data);
        } catch (Exception $e) {
            $this->latestException = $e;
        }
    }

    /**
     * @When I edit CMS page :cmsPageReference with following properties:
     */
    public function editCmsPage($cmsPageReference, TableNode $node)
    {
        $cmsId = (int) SharedStorage::getStorage()->get($cmsPageReference)->id;
        $command = new EditCmsPageCommand($cmsId);
        $data = $node->getRowsHash();

        if (isset($data['meta_title'])) {
            $command->setLocalizedTitle([$this->getDefaultLangId() => $data['meta_title']]);
        }
        if (isset($data['head_seo_title'])) {
            $command->setLocalizedMetaTitle([$this->getDefaultLangId() => $data['head_seo_title']]);
        }
        if (isset($data['meta_description'])) {
            $command->setLocalizedMetaDescription([$this->getDefaultLangId() => $data['meta_description']]);
        }
        if (isset($data['link_rewrite'])) {
            $command->setLocalizedFriendlyUrl([$this->getDefaultLangId() => $data['link_rewrite']]);
        }
        if (isset($data['content'])) {
            $command->setLocalizedContent([$this->getDefaultLangId() => $data['content']]);
        }
        if (isset($data['indexation'])) {
            $command->setIsIndexedForSearch(PrimitiveUtils::castStringBooleanIntoBoolean($data['indexation']));
        }
        if (isset($data['active'])) {
            $command->setIsDisplayed(PrimitiveUtils::castStringBooleanIntoBoolean($data['active']));
        }
        if (isset($data['id_cms_category'])) {
            $command->setCmsPageCategoryId((int) $data['id_cms_category']);
        }

        try {
            $this->getCommandBus()->handle($command);
            SharedStorage::getStorage()->set($cmsPageReference, new CMS($cmsId));
        } catch (Exception $e) {
            $this->latestException = $e;
        }
    }

    /**
     * @When I edit CMS page :cmsPageReference with following localized properties:
     */
    public function editCmsPageWithLocalizedProperties(string $cmsPageReference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new EditCmsPageCommand((int) SharedStorage::getStorage()->get($cmsPageReference)->id);

        if (isset($data['meta_title'])) {
            $command->setLocalizedTitle($data['meta_title']);
        }
        if (isset($data['head_seo_title'])) {
            $command->setLocalizedMetaTitle($data['head_seo_title']);
        }
        if (isset($data['meta_description'])) {
            $command->setLocalizedMetaDescription($data['meta_description']);
        }
        if (isset($data['link_rewrite'])) {
            $command->setLocalizedFriendlyUrl($data['link_rewrite']);
        }
        if (isset($data['content'])) {
            $command->setLocalizedContent($data['content']);
        }

        $this->getCommandBus()->handle($command);
    }

    /**
     * @Then CMS page :cmsPageReference should have following localized properties:
     */
    public function assertCmsPageLocalizedProperties(string $cmsPageReference, TableNode $table): void
    {
        /** @var EditableCmsPage $cmsPage */
        $cmsPage = $this->getQueryBus()->handle(
            new GetCmsPageForEditing((int) SharedStorage::getStorage()->get($cmsPageReference)->id)
        );

        $this->assertLocalizedValues($this->localizeByRows($table), [
            'meta_title' => $cmsPage->getLocalizedTitle(),
            'head_seo_title' => $cmsPage->getLocalizedMetaTitle(),
            'meta_description' => $cmsPage->getLocalizedMetaDescription(),
            'link_rewrite' => $cmsPage->getLocalizedFriendlyUrl(),
            'content' => $cmsPage->getLocalizedContent(),
        ]);
    }

    /**
     * @When I add CMS page category :reference with following localized properties:
     */
    public function addCmsPageCategoryWithLocalizedProperties(string $reference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new AddCmsPageCategoryCommand(
            $data['name'],
            $data['link_rewrite'],
            CmsPageCategoryId::ROOT_CMS_PAGE_CATEGORY_ID,
            true
        );
        $command->setLocalisedDescription($data['description'] ?? []);
        $command->setLocalisedMetaTitle($data['meta_title'] ?? []);
        $command->setLocalisedMetaDescription($data['meta_description'] ?? []);
        $command->setShopAssociation([$this->getDefaultShopId()]);

        /** @var CmsPageCategoryId $categoryId */
        $categoryId = $this->getCommandBus()->handle($command);
        SharedStorage::getStorage()->set($reference, $categoryId->getValue());
    }

    /**
     * @When I edit CMS page category :reference with following localized properties:
     */
    public function editCmsPageCategoryWithLocalizedProperties(string $reference, TableNode $table): void
    {
        $data = $this->localizeByRows($table);
        $command = new EditCmsPageCategoryCommand((int) SharedStorage::getStorage()->get($reference));

        if (isset($data['name'])) {
            $command->setLocalisedName($data['name']);
        }
        if (isset($data['link_rewrite'])) {
            $command->setLocalisedFriendlyUrl($data['link_rewrite']);
        }
        if (isset($data['description'])) {
            $command->setLocalisedDescription($data['description']);
        }
        if (isset($data['meta_title'])) {
            $command->setLocalisedMetaTitle($data['meta_title']);
        }
        if (isset($data['meta_description'])) {
            $command->setLocalisedMetaDescription($data['meta_description']);
        }

        $this->getCommandBus()->handle($command);
    }

    /**
     * @Then CMS page category :reference should have following localized properties:
     */
    public function assertCmsPageCategoryLocalizedProperties(string $reference, TableNode $table): void
    {
        /** @var EditableCmsPageCategory $category */
        $category = $this->getQueryBus()->handle(
            new GetCmsPageCategoryForEditing((int) SharedStorage::getStorage()->get($reference))
        );

        $this->assertLocalizedValues($this->localizeByRows($table), [
            'name' => $category->getLocalisedName(),
            'link_rewrite' => $category->getLocalisedFriendlyUrl(),
            'description' => $category->getLocalisedDescription(),
            'meta_title' => $category->getMetaTitle(),
            'meta_description' => $category->getLocalisedMetaDescription(),
        ]);
    }

    /**
     * @When /^I (enable|disable) CMS pages: "(.*)" in bulk action?$/
     */
    public function bulkToggleDisplayStatus($action, $cmsPageReferences)
    {
        $idsByReferences = [];

        foreach (PrimitiveUtils::castStringArrayIntoArray($cmsPageReferences) as $cmsPageReference) {
            $cms = SharedStorage::getStorage()->get($cmsPageReference);
            $idsByReferences[$cmsPageReference] = (int) $cms->id;
        }

        if ('enable' === $action) {
            $this->getQueryBus()->handle(new BulkEnableCmsPageCommand($idsByReferences));
        } else {
            $this->getQueryBus()->handle(new BulkDisableCmsPageCommand($idsByReferences));
        }

        foreach ($idsByReferences as $cmsPageReference => $id) {
            SharedStorage::getStorage()->set($cmsPageReference, new CMS($id));
        }
    }

    /**
     * @When I toggle CMS page :cmsPageReference display status
     */
    public function toggleDisplayStatus($cmsPageReference)
    {
        /** @var CMS $cms */
        $cms = SharedStorage::getStorage()->get($cmsPageReference);
        $cmsId = (int) $cms->id;
        $this->getCommandBus()->handle(new ToggleCmsPageStatusCommand($cmsId));

        SharedStorage::getStorage()->set($cmsPageReference, new CMS($cmsId));
    }

    /**
     * @Given CMS pages: :cmsPageReferences exists
     */
    public function createMultipleCmsPages($cmsPageReferences)
    {
        $cmsPageReferences = explode(',', $cmsPageReferences);

        foreach ($cmsPageReferences as $ref) {
            $data = $this->getValidDataForCmsPageCreation();
            $data['active'] = false;
            $this->createCmsPageUsingCommand($ref, $data);
        }
    }

    /**
     * @When I delete CMS page :cmsPageReference
     */
    public function deleteCmsPage($cmsPageReference)
    {
        $cmsPageId = (int) SharedStorage::getStorage()->get($cmsPageReference)->id;

        $this->getCommandBus()->handle(new DeleteCmsPageCommand($cmsPageId));
    }

    /**
     * @When I delete CMS pages: :cmsPageReferences using bulk action
     */
    public function bulkDeleteCmsPages($cmsPageReferences)
    {
        $idsByReferences = [];

        foreach (PrimitiveUtils::castStringArrayIntoArray($cmsPageReferences) as $cmsPageReference) {
            $cms = SharedStorage::getStorage()->get($cmsPageReference);
            $idsByReferences[$cmsPageReference] = (int) $cms->id;
        }
        $this->getCommandBus()->handle(new BulkDeleteCmsPageCommand($idsByReferences));
    }

    /**
     * @Then CMS pages: :cmsPageReferences should be deleted
     */
    public function assertCmsPagesAreDeleted($cmsPageReferences)
    {
        foreach (PrimitiveUtils::castStringArrayIntoArray($cmsPageReferences) as $cmsPageReference) {
            $this->assertCmsPageIsDeleted($cmsPageReference);
        }
    }

    /**
     * @Then CMS page :cmsPageReference should be deleted
     */
    public function assertCmsPageIsDeleted($cmsPageReference)
    {
        $cmsPageId = (int) SharedStorage::getStorage()->get($cmsPageReference)->id;

        try {
            $this->getQueryBus()->handle(new GetCmsPageForEditing($cmsPageId));
            throw new NoExceptionAlthoughExpectedException(sprintf('CMS page "%s" was found, but it was expected to be deleted', $cmsPageReference));
        } catch (CmsPageNotFoundException $e) {
            SharedStorage::getStorage()->clear($cmsPageReference);
        }
    }

    /**
     * @Then /^CMS page "(.*)" indexation for search engines should be (enabled|disabled)?$/
     */
    public function assertIndexationStatus($cmsPageReference, $status)
    {
        /** @var CMS $cmsPage */
        $cmsPage = SharedStorage::getStorage()->get($cmsPageReference);
        $isEnabled = $status === 'enabled';
        if ($isEnabled !== (bool) $cmsPage->indexation) {
            throw new RuntimeException(sprintf('Cms page "%s" indexation is %s, but it was expected to be %s', $cmsPageReference, $cmsPage->indexation ? 'enabled' : 'disabled', $status));
        }
    }

    /**
     * @Then /^CMS pages: "(.*)" should be (displayed|not displayed)?$/
     */
    public function assertMultipleCmsPagesDisplayStatus($cmsPageReferences, $status)
    {
        foreach (PrimitiveUtils::castStringArrayIntoArray($cmsPageReferences) as $cmsPageReference) {
            $this->assertDisplayStatus($cmsPageReference, $status);
        }
    }

    /**
     * @Then /^CMS page "(.*)" should be (displayed|not displayed)?$/
     */
    public function assertDisplayStatus($cmsPageReference, $status)
    {
        /** @var CMS $cmsPage */
        $cmsPage = SharedStorage::getStorage()->get($cmsPageReference);
        $isEnabled = $status === 'displayed';
        if ($isEnabled !== (bool) $cmsPage->active) {
            throw new RuntimeException(sprintf('Cms page "%s" is %s, but it was expected to be %s', $cmsPageReference, $cmsPage->active ? 'displayed' : 'not displayed', $status));
        }
    }

    /**
     * @Then /^CMS page "(.+)" "(.+)" in default language should be '([^']+)'$/
     */
    public function assertFieldValue($cmsPageReference, $field, $value)
    {
        /** @var CMS $cmsPage */
        $cmsPage = SharedStorage::getStorage()->get($cmsPageReference);
        if ($cmsPage->$field[$this->getDefaultLangId()] !== $value) {
            throw new RuntimeException(sprintf('Cms page "%s" has "%s" %s, but "%s" was expected.', $cmsPageReference, $cmsPage->$field[$this->getDefaultLangId()], $field, $value));
        }
    }

    /**
     * @Then CMS page :cmsPageReference :field field in default language should be empty
     */
    public function assertFieldIsEmpty($cmsPageReference, $field)
    {
        /** @var CMS $cmsPage */
        $cmsPage = SharedStorage::getStorage()->get($cmsPageReference);
        if ($cmsPage->$field[$this->getDefaultLangId()] !== '') {
            throw new RuntimeException(sprintf('Cms page "%s" has "%s" %s, but it was expected to be empty', $cmsPageReference, $cmsPage->$field[$this->getDefaultLangId()], $field));
        }
    }

    /**
     * @Then /^I should get error message '(.+)'$/
     */
    public function assertExceptionWasThrown($message)
    {
        if ($this->latestException instanceof Exception) {
            if ($this->latestException->getMessage() !== $message) {
                throw new RuntimeException(sprintf('Got error message "%s", but expected %s', $this->latestException->getMessage(), $message));
            }

            return true;
        }

        throw new NoExceptionAlthoughExpectedException('No exception was thrown in latest result');
    }

    /**
     * @When I add CMS page category :name with parent id :parentId
     */
    public function addCmsPageCategoryWithParent(string $name, int $parentId): void
    {
        $command = new AddCmsPageCategoryCommand(
            [$this->getDefaultLangId() => $name],
            [$this->getDefaultLangId() => 'cms-category-' . $parentId],
            $parentId,
            true
        );
        $command->setLocalisedDescription([$this->getDefaultLangId() => '']);
        $command->setLocalisedMetaTitle([$this->getDefaultLangId() => '']);
        $command->setLocalisedMetaDescription([$this->getDefaultLangId() => '']);
        $command->setShopAssociation([$this->getDefaultShopId()]);

        try {
            $this->getCommandBus()->handle($command);
        } catch (CmsPageCategoryException $e) {
            $this->latestException = $e;
        }
    }

    /**
     * @Then I should get an error that the cms page category was not found
     */
    public function assertLastErrorIsCmsPageCategoryNotFound(): void
    {
        if (!$this->latestException instanceof CmsPageCategoryNotFoundException) {
            throw new NoExceptionAlthoughExpectedException(sprintf('Expected a CmsPageCategoryNotFoundException, got %s', null === $this->latestException ? 'none' : get_class($this->latestException)));
        }
        $this->latestException = null;
    }

    /**
     * @Then the cms page category with id :id should have no parent
     */
    public function assertCmsPageCategoryHasNoParent(int $id): void
    {
        /** @var EditableCmsPageCategory $category */
        $category = $this->getQueryBus()->handle(new GetCmsPageCategoryForEditing($id));

        if (null !== $category->getParentId()) {
            throw new RuntimeException(sprintf('Cms page category %d was expected to have no parent, got %d', $id, $category->getParentId()->getValue()));
        }
    }

    /**
     * @Given cms category with id :id does not exist
     */
    public function assertCmsCategoryWithIdDoesNotExist($id)
    {
        try {
            $query = new GetCmsPageCategoryForEditing((int) $id);
            $this->getQueryBus()->handle($query);

            throw new NoExceptionAlthoughExpectedException(sprintf('Cms category with id "%s" expected to not exist, but it exists', $id));
        } catch (CmsPageCategoryNotFoundException $e) {
        }
    }

    /**
     * @param string $cmsPageReference
     * @param array $data
     */
    private function createCmsPageUsingCommand($cmsPageReference, array $data)
    {
        $command = new AddCmsPageCommand(
            (int) $data['id_cms_category'],
            [$this->getDefaultLangId() => $data['meta_title']],
            [$this->getDefaultLangId() => $data['head_seo_title']],
            [$this->getDefaultLangId() => $data['meta_description']],
            [$this->getDefaultLangId() => $data['link_rewrite']],
            [$this->getDefaultLangId() => $data['content']],
            PrimitiveUtils::castStringBooleanIntoBoolean($data['indexation']),
            PrimitiveUtils::castStringBooleanIntoBoolean($data['active']),
            [$this->getDefaultShopId()]
        );

        /** @var CmsPageId $cmsPageId */
        $cmsPageId = $this->getCommandBus()->handle($command);

        SharedStorage::getStorage()->set($cmsPageReference, new CMS($cmsPageId->getValue()));
    }

    /**
     * Provides reusable valid data for cms creation.
     *
     * @return array
     */
    private function getValidDataForCmsPageCreation()
    {
        return [
            'id_cms_category' => CmsPageCategoryId::ROOT_CMS_PAGE_CATEGORY_ID,
            'meta_title' => 'Special delivery options',
            'head_seo_title' => 'delivery options',
            'meta_description' => 'Our special delivery options',
            'link_rewrite' => 'delivery-options',
            'content' => '<div> <h5> Delivery <img src="../delivery/options.jpg" alt="" /></h5> </div>',
            'indexation' => true,
            'active' => true,
        ];
    }

    /**
     * @param array<string, array<int, string>> $expectedValues
     * @param array<string, array<int, string>> $actualValues
     */
    private function assertLocalizedValues(array $expectedValues, array $actualValues): void
    {
        foreach ($expectedValues as $field => $localizedValues) {
            foreach ($localizedValues as $langId => $expectedValue) {
                Assert::assertSame($expectedValue, $actualValues[$field][$langId] ?? null, sprintf('Unexpected %s for language %d', $field, $langId));
            }
        }
    }
}

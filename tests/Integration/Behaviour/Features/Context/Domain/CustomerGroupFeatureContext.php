<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Exception;
use PHPUnit\Framework\Assert;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\Category\Exception\CategoryNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\AddCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\BulkDeleteCustomerGroupsCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\DeleteCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Command\EditCustomerGroupCommand;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\BulkCustomerGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\CannotDeleteGroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Exception\GroupNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetCustomerGroupForEditing;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\Query\GetDefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\DefaultCustomerGroups;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCategoryReduction;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\QueryResult\EditableCustomerGroup;
use PrestaShop\PrestaShop\Core\Domain\Customer\Group\ValueObject\GroupId;
use PrestaShop\PrestaShop\Core\Domain\Module\Exception\ModuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use RuntimeException;
use Tests\Integration\Behaviour\Features\Context\CommonFeatureContext;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;
use Throwable;

class CustomerGroupFeatureContext extends AbstractDomainFeatureContext
{
    /**
     * @When I create a customer group :customerGroupReference with the following details:
     *
     * @param string $customerGroupReference
     * @param TableNode $tableNode
     *
     * @throws Exception
     */
    public function createCustomerGroupUsingCommand(string $customerGroupReference, TableNode $tableNode)
    {
        $data = $this->localizeByRows($tableNode);

        try {
            $command = new AddCustomerGroupCommand(
                $data['name'],
                new DecimalNumber($data['reduction']),
                PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']),
                PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrices']),
                $this->referencesToIds($data['shopIds'])
            );

            /** @var GroupId $id */
            $id = $this->getCommandBus()->handle($command);
            $this->getSharedStorage()->set($customerGroupReference, $id->getValue());
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I update customer group :customerGroupReference with the following details:
     *
     * @param string $customerGroupReference
     * @param TableNode $tableNode
     *
     * @throws Exception
     */
    public function updateCustomerGroupUsingCommand(string $customerGroupReference, TableNode $tableNode)
    {
        $data = $this->localizeByRows($tableNode);

        try {
            $command = new EditCustomerGroupCommand($this->referenceToId($customerGroupReference));
            if (!empty($data['name'])) {
                $command->setLocalizedNames($data['name']);
            }
            if (!empty($data['reduction'])) {
                $command->setReductionPercent(new DecimalNumber($data['reduction']));
            }
            if (!empty($data['displayPriceTaxExcluded'])) {
                $command->setDisplayPriceTaxExcluded(PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']));
            }
            if (!empty($data['showPrices'])) {
                $command->setShowPrices(PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrices']));
            }
            if (!empty($data['shopIds'])) {
                $command->setShopIds($this->referencesToIds($data['shopIds']));
            }
            if (isset($data['categoryReductions'])) {
                $command->setCategoryReductions($this->parseCategoryReductions($data['categoryReductions']));
            }
            if (isset($data['authorizedModules'])) {
                if (empty($data['authorizedModulesShop'])) {
                    throw new RuntimeException('The authorized modules are set for one shop, authorizedModulesShop is required');
                }
                $command->setAuthorizedModuleIds(
                    $this->referenceToId($data['authorizedModulesShop']),
                    $this->parseModuleIds($data['authorizedModules'])
                );
            }

            $this->getCommandBus()->handle($command);
        } catch (GroupException|CategoryNotFoundException|ModuleNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then customer group :customerGroupReference should have no authorized modules for shop :shopReference
     */
    public function assertNoAuthorizedModulesForShop(string $customerGroupReference, string $shopReference): void
    {
        // Read from the table: the query ignores the shops the group is not associated to
        $authorizedModulesCount = $this->getConnection()->createQueryBuilder()
            ->select('COUNT(*)')
            ->from(_DB_PREFIX_ . 'module_group', 'mg')
            ->where('mg.id_group = :groupId')
            ->andWhere('mg.id_shop = :shopId')
            ->setParameter('groupId', $this->referenceToId($customerGroupReference))
            ->setParameter('shopId', $this->referenceToId($shopReference))
            ->executeQuery()
            ->fetchOne()
        ;

        Assert::assertSame(0, (int) $authorizedModulesCount);
    }

    /**
     * @Then customer group :customerGroupReference should have access to category :categoryReference
     */
    public function assertCategoryAccess(string $customerGroupReference, string $categoryReference): void
    {
        $accessibleCategoryIds = $this->getConnection()->createQueryBuilder()
            ->select('cg.id_category')
            ->from(_DB_PREFIX_ . 'category_group', 'cg')
            ->where('cg.id_group = :groupId')
            ->setParameter('groupId', $this->referenceToId($customerGroupReference))
            ->executeQuery()
            ->fetchFirstColumn()
        ;

        Assert::assertContains($this->referenceToId($categoryReference), array_map('intval', $accessibleCategoryIds));
    }

    /**
     * @Then the products of category :categoryReference should have a cached reduction of :reductionPercent% for customer group :customerGroupReference
     */
    public function assertProductReductionCache(string $categoryReference, string $reductionPercent, string $customerGroupReference): void
    {
        $productIds = $this->getCategoryProductIds($categoryReference);
        Assert::assertNotEmpty($productIds, sprintf('Category %s has no products to check', $categoryReference));

        $cachedReductions = $this->getCachedProductReductions($customerGroupReference, $productIds);
        $expectedReduction = (new DecimalNumber($reductionPercent))->dividedBy(new DecimalNumber('100'));
        foreach ($productIds as $productId) {
            Assert::assertArrayHasKey($productId, $cachedReductions, sprintf('Product #%d has no cached reduction', $productId));
            Assert::assertTrue(
                $expectedReduction->equals(new DecimalNumber((string) $cachedReductions[$productId])),
                sprintf('Expected cached reduction %s for product #%d, got %s', $expectedReduction, $productId, $cachedReductions[$productId])
            );
        }
    }

    /**
     * @Then customer group :customerGroupReference should have no cached product reductions
     */
    public function assertNoProductReductionCache(string $customerGroupReference): void
    {
        $cachedReductionsCount = $this->getConnection()->createQueryBuilder()
            ->select('COUNT(*)')
            ->from(_DB_PREFIX_ . 'product_group_reduction_cache', 'pgrc')
            ->where('pgrc.id_group = :groupId')
            ->setParameter('groupId', $this->referenceToId($customerGroupReference))
            ->executeQuery()
            ->fetchOne()
        ;

        Assert::assertSame(0, (int) $cachedReductionsCount);
    }

    /**
     * @return int[]
     */
    private function getInstalledModuleIds(): array
    {
        return array_map('intval', $this->getConnection()->createQueryBuilder()
            ->select('m.id_module')
            ->from(_DB_PREFIX_ . 'module', 'm')
            ->orderBy('m.id_module', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn()
        );
    }

    /**
     * @Then I should get an error that the customer group is not associated to the shop of the modules
     */
    public function assertLastErrorIsModulesShopNotAssociated(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::MODULES_SHOP_NOT_ASSOCIATED);
    }

    /**
     * @Then I should get an error that a default customer group cannot be removed from its shop
     */
    public function assertLastErrorIsDefaultGroupShopRemoved(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::DEFAULT_GROUP_SHOP_REMOVED);
    }

    /**
     * @Then I should get an error that the employee has no access to the shop
     */
    public function assertLastErrorIsUnauthorizedShop(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::UNAUTHORIZED_SHOP);
    }

    /**
     * @Then I should get an error that the category reduction is invalid
     */
    public function assertLastErrorIsInvalidCategoryReduction(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_CATEGORY_REDUCTION);
    }

    /**
     * @Then I should get an error that the category already has a reduction
     */
    public function assertLastErrorIsDuplicateCategoryReduction(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::DUPLICATE_CATEGORY_REDUCTION);
    }

    /**
     * @Then I should get an error that the category was not found
     */
    public function assertLastErrorIsCategoryNotFound(): void
    {
        $this->assertLastErrorIs(CategoryNotFoundException::class);
    }

    /**
     * @Then I should get an error that the module was not found
     */
    public function assertLastErrorIsModuleNotFound(): void
    {
        $this->assertLastErrorIs(ModuleNotFoundException::class);
    }

    /**
     * @Then I should get an error that the customer group reduction is invalid
     */
    public function assertLastErrorIsInvalidReduction(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_REDUCTION);
    }

    /**
     * @Then I should get an error that the customer group name is invalid
     */
    public function assertLastErrorIsInvalidName(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_NAME);
    }

    /**
     * @When I delete customer group :customerGroupReference
     *
     * @param string $customerGroupReference
     */
    public function deleteCustomerGroupUsingCommand(string $customerGroupReference)
    {
        try {
            $this->getCommandBus()->handle(new DeleteCustomerGroupCommand($this->referenceToId($customerGroupReference)));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete customer groups :customerGroupReferences
     */
    public function bulkDeleteCustomerGroups(string $customerGroupReferences): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteCustomerGroupsCommand($this->referencesToIds($customerGroupReferences)));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I bulk delete an empty list of customer groups
     */
    public function bulkDeleteEmptyListOfCustomerGroups(): void
    {
        try {
            $this->getCommandBus()->handle(new BulkDeleteCustomerGroupsCommand([]));
        } catch (GroupException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Given the default customer groups for all shops are referenced as :visitorsReference, :guestsReference and :customersReference
     */
    public function referenceDefaultCustomerGroups(string $visitorsReference, string $guestsReference, string $customersReference): void
    {
        $defaultGroups = $this->getQueryBus()->handle(new GetDefaultCustomerGroups(ShopConstraint::allShops(), $this->getDefaultLangId()));

        $this->getSharedStorage()->set($visitorsReference, $defaultGroups->getVisitorsGroupId());
        $this->getSharedStorage()->set($guestsReference, $defaultGroups->getGuestsGroupId());
        $this->getSharedStorage()->set($customersReference, $defaultGroups->getCustomersGroupId());
    }

    /**
     * @Given the default customer groups for shop :shopReference are :visitorsReference, :guestsReference and :customersReference
     */
    public function setShopDefaultCustomerGroups(
        string $shopReference,
        string $visitorsReference,
        string $guestsReference,
        string $customersReference
    ): void {
        $configuration = $this->getContainer()->get('prestashop.adapter.legacy.configuration');
        $shopConstraint = ShopConstraint::shop($this->referenceToId($shopReference));

        $configuration->set('PS_UNIDENTIFIED_GROUP', $this->referenceToId($visitorsReference), $shopConstraint);
        $configuration->set('PS_GUEST_GROUP', $this->referenceToId($guestsReference), $shopConstraint);
        $configuration->set('PS_CUSTOMER_GROUP', $this->referenceToId($customersReference), $shopConstraint);
    }

    /**
     * @Given the default customer groups for shop group :shopGroupReference are :visitorsReference, :guestsReference and :customersReference
     */
    public function setShopGroupDefaultCustomerGroups(
        string $shopGroupReference,
        string $visitorsReference,
        string $guestsReference,
        string $customersReference
    ): void {
        $configuration = $this->getContainer()->get('prestashop.adapter.legacy.configuration');
        $shopConstraint = ShopConstraint::shopGroup($this->referenceToId($shopGroupReference));

        $configuration->set('PS_UNIDENTIFIED_GROUP', $this->referenceToId($visitorsReference), $shopConstraint);
        $configuration->set('PS_GUEST_GROUP', $this->referenceToId($guestsReference), $shopConstraint);
        $configuration->set('PS_CUSTOMER_GROUP', $this->referenceToId($customersReference), $shopConstraint);
    }

    /**
     * @Then the default customer groups for shop :shopReference should be named :visitorsName, :guestsName and :customersName
     */
    public function assertShopDefaultCustomerGroupNames(
        string $shopReference,
        string $visitorsName,
        string $guestsName,
        string $customersName
    ): void {
        /** @var DefaultCustomerGroups $defaultGroups */
        $defaultGroups = $this->getQueryBus()->handle(new GetDefaultCustomerGroups(
            ShopConstraint::shop($this->referenceToId($shopReference)),
            $this->getDefaultLangId()
        ));

        Assert::assertSame($visitorsName, $defaultGroups->getVisitorsGroupName());
        Assert::assertSame($guestsName, $defaultGroups->getGuestsGroupName());
        Assert::assertSame($customersName, $defaultGroups->getCustomersGroupName());
    }

    /**
     * @Then I should get an error that a default customer group cannot be deleted
     */
    public function assertDefaultCustomerGroupCannotBeDeleted(): void
    {
        $this->assertLastErrorIs(CannotDeleteGroupException::class, CannotDeleteGroupException::GROUP_USED_AS_DEFAULT);
    }

    /**
     * @Then I should get a bulk customer group exception refusing :expectedErrorsCount default group(s)
     */
    public function assertBulkExceptionRefusingDefaultGroups(int $expectedErrorsCount): void
    {
        /** @var BulkCustomerGroupException $lastError */
        $lastError = $this->assertLastErrorIs(BulkCustomerGroupException::class, BulkCustomerGroupException::FAILED_BULK_DELETE);
        $errorsSummary = implode(' | ', array_map(fn (Throwable $e) => $e::class . ': ' . $e->getMessage(), $lastError->getExceptions()));

        Assert::assertCount($expectedErrorsCount, $lastError->getExceptions(), $errorsSummary);
        foreach ($lastError->getExceptions() as $exception) {
            Assert::assertInstanceOf(CannotDeleteGroupException::class, $exception, $errorsSummary);
            Assert::assertSame(CannotDeleteGroupException::GROUP_USED_AS_DEFAULT, $exception->getCode(), $errorsSummary);
        }
    }

    /**
     * @Then I should get an error that the customer group id is invalid
     */
    public function assertLastErrorIsInvalidId(): void
    {
        $this->assertLastErrorIs(GroupConstraintException::class, GroupConstraintException::INVALID_ID);
    }

    /**
     * Only the rows of the table are checked. The modules are read for authorizedModulesShop, without it they are not
     * read at all (null).
     *
     * @Then customer group :customerGroupReference should have the following values:
     */
    public function assertQueryCustomerGroupProperties(string $customerGroupReference, TableNode $tableNode): void
    {
        $data = $this->localizeByRows($tableNode);
        /** @var EditableCustomerGroup $customerGroup */
        $customerGroup = $this->getQueryBus()->handle(new GetCustomerGroupForEditing(
            $this->referenceToId($customerGroupReference),
            empty($data['authorizedModulesShop']) ? null : $this->referenceToId($data['authorizedModulesShop'])
        ));

        foreach ($data['name'] ?? [] as $languageId => $name) {
            Assert::assertSame($name, $customerGroup->getLocalizedNames()[$languageId] ?? null);
        }
        if (isset($data['reduction'])) {
            Assert::assertTrue(
                (new DecimalNumber($data['reduction']))->equals($customerGroup->getReduction()),
                sprintf('Expected reduction %s, got %s', $data['reduction'], $customerGroup->getReduction())
            );
        }
        if (isset($data['displayPriceTaxExcluded'])) {
            Assert::assertSame(PrimitiveUtils::castStringBooleanIntoBoolean($data['displayPriceTaxExcluded']), $customerGroup->displayPriceTaxExcluded());
        }
        if (isset($data['showPrices'])) {
            Assert::assertSame(PrimitiveUtils::castStringBooleanIntoBoolean($data['showPrices']), $customerGroup->showPrices());
        }
        if (isset($data['shopIds'])) {
            Assert::assertEquals($this->referencesToIds($data['shopIds']), $customerGroup->getShopIds());
        }
        if (isset($data['categoryReductions'])) {
            $this->assertCategoryReductions($this->parseCategoryReductions($data['categoryReductions']), $customerGroup->getCategoryReductions());
        }
        if (isset($data['authorizedModules'])) {
            Assert::assertSame($this->parseExpectedModuleIds($data['authorizedModules']), $customerGroup->getAuthorizedModuleIds());
        }
    }

    /**
     * @Given customer group :customerGroupReference exists
     */
    public function assertCustomerGroupExists(string $customerGroupReference): void
    {
        $caughtException = null;
        try {
            $this->getCustomerGroupForEditing($customerGroupReference);
        } catch (GroupNotFoundException $e) {
            $caughtException = $e;
        }
        Assert::assertNull($caughtException, sprintf('Customer group %s was not found', $customerGroupReference));
    }

    /**
     * @Then customer group :customerGroupReference does not exist
     */
    public function assertCustomerGroupDoesNotExist(string $customerGroupReference): void
    {
        $caughtException = null;
        try {
            $this->getCustomerGroupForEditing($customerGroupReference);
        } catch (GroupNotFoundException $e) {
            $caughtException = $e;
        }
        Assert::assertInstanceOf(GroupNotFoundException::class, $caughtException, sprintf('Customer group %s should not exist', $customerGroupReference));
    }

    /**
     * @param string $customerGroupReference
     *
     * @return EditableCustomerGroup
     */
    private function getCustomerGroupForEditing(string $customerGroupReference): EditableCustomerGroup
    {
        return $this->getQueryBus()->handle(new GetCustomerGroupForEditing($this->getSharedStorage()->get($customerGroupReference), null));
    }

    /**
     * @param array<int, array{categoryId: int, reduction: string}> $expectedReductions
     * @param EditableCategoryReduction[] $actualReductions
     */
    private function assertCategoryReductions(array $expectedReductions, array $actualReductions): void
    {
        $actualReductionsByCategory = [];
        foreach ($actualReductions as $actualReduction) {
            $actualReductionsByCategory[$actualReduction->getCategoryId()] = $actualReduction->getReductionPercent();
        }

        Assert::assertEqualsCanonicalizing(array_column($expectedReductions, 'categoryId'), array_keys($actualReductionsByCategory));
        foreach ($expectedReductions as $expectedReduction) {
            $actualReduction = $actualReductionsByCategory[$expectedReduction['categoryId']];
            Assert::assertTrue(
                (new DecimalNumber($expectedReduction['reduction']))->equals($actualReduction),
                sprintf('Expected reduction %s for category #%d, got %s', $expectedReduction['reduction'], $expectedReduction['categoryId'], $actualReduction)
            );
        }
    }

    /**
     * "null" when the modules are not readable, "all installed modules", or a list of module references.
     *
     * @return int[]|null
     */
    private function parseExpectedModuleIds(string $moduleReferences): ?array
    {
        if ('null' === $moduleReferences) {
            return null;
        }
        if ('all installed modules' === $moduleReferences) {
            return $this->getInstalledModuleIds();
        }

        $moduleIds = $this->referencesToIds($moduleReferences);
        sort($moduleIds);

        return $moduleIds;
    }

    /**
     * Parses "category1:10, category2:2.5" into the command format.
     *
     * @return array<int, array{categoryId: int, reduction: string}>
     */
    private function parseCategoryReductions(string $categoryReductions): array
    {
        if ('' === trim($categoryReductions)) {
            return [];
        }

        return array_map(function (string $categoryReduction): array {
            [$categoryReference, $reduction] = array_map('trim', explode(':', $categoryReduction));

            return [
                'categoryId' => $this->referenceOrRawId($categoryReference),
                'reduction' => $reduction,
            ];
        }, explode(',', $categoryReductions));
    }

    /**
     * Raw IDs are accepted to send a module that does not exist.
     *
     * @return int[]
     */
    private function parseModuleIds(string $moduleReferences): array
    {
        if ('' === trim($moduleReferences)) {
            return [];
        }

        return array_map(
            fn (string $moduleReference): int => $this->referenceOrRawId(trim($moduleReference)),
            explode(',', $moduleReferences)
        );
    }

    /**
     * Raw IDs allow referencing entities that do not exist.
     */
    private function referenceOrRawId(string $reference): int
    {
        return $this->getSharedStorage()->exists($reference) ? $this->referenceToId($reference) : (int) $reference;
    }

    /**
     * @return int[]
     */
    private function getCategoryProductIds(string $categoryReference): array
    {
        return array_map('intval', $this->getConnection()->createQueryBuilder()
            ->select('cp.id_product')
            ->from(_DB_PREFIX_ . 'category_product', 'cp')
            ->where('cp.id_category = :categoryId')
            ->setParameter('categoryId', $this->referenceToId($categoryReference))
            ->executeQuery()
            ->fetchFirstColumn()
        );
    }

    /**
     * @param int[] $productIds
     *
     * @return array<int, string> cached reductions indexed by product ID
     */
    private function getCachedProductReductions(string $customerGroupReference, array $productIds): array
    {
        $rows = $this->getConnection()->createQueryBuilder()
            ->select('pgrc.id_product, pgrc.reduction')
            ->from(_DB_PREFIX_ . 'product_group_reduction_cache', 'pgrc')
            ->where('pgrc.id_group = :groupId')
            ->andWhere('pgrc.id_product IN (:productIds)')
            ->setParameter('groupId', $this->referenceToId($customerGroupReference))
            ->setParameter('productIds', $productIds, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative()
        ;

        return array_column($rows, 'reduction', 'id_product');
    }

    private function getConnection(): Connection
    {
        return CommonFeatureContext::getContainer()->get('doctrine.dbal.default_connection');
    }
}

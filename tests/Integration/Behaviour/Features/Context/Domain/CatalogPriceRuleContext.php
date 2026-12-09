<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Integration\Behaviour\Features\Context\Domain;

use Behat\Gherkin\Node\TableNode;
use Country;
use Currency;
use DateTime;
use DateTimeInterface;
use Group;
use Language;
use PHPUnit\Framework\Assert;
use PrestaShop\Decimal\DecimalNumber;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\AddCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\BulkDeleteCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Command\EditCatalogPriceRuleCommand;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\BulkCatalogPriceRuleException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CatalogPriceRuleConstraintException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CatalogPriceRuleException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Exception\CatalogPriceRuleNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Query\GetCatalogPriceRuleForEditing;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\Query\GetCatalogPriceRuleListForProduct;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\QueryResult\CatalogPriceRuleForListing;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\QueryResult\CatalogPriceRuleList;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\QueryResult\EditableCatalogPriceRule;
use PrestaShop\PrestaShop\Core\Domain\CatalogPriceRule\ValueObject\CatalogPriceRuleId;
use PrestaShop\PrestaShop\Core\Domain\Exception\DomainConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductConstraintException;
use PrestaShop\PrestaShop\Core\Domain\Product\Exception\ProductNotFoundException;
use PrestaShop\PrestaShop\Core\Domain\ValueObject\Reduction;
use PrestaShop\PrestaShop\Core\Util\DateTime\DateTime as DateTimeUtil;
use PrestaShopException;
use RuntimeException;
use Shop;
use SpecificPriceRule;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Tests\Integration\Behaviour\Features\Context\Util\PrimitiveUtils;

class CatalogPriceRuleContext extends AbstractDomainFeatureContext
{
    /**
     * @When I add catalog price rule :catalogPriceRuleReference with following details:
     *
     * @param string $catalogPriceRuleReference
     * @param TableNode $tableNode
     */
    public function addCatalogPriceRule(string $catalogPriceRuleReference, TableNode $tableNode): void
    {
        try {
            $command = $this->createAddCatalogPriceRuleCommand($tableNode);

            /** @var CatalogPriceRuleId $catalogPriceRuleId */
            $catalogPriceRuleId = $this->getCommandBus()->handle($command);

            $this->getSharedStorage()->set($catalogPriceRuleReference, $catalogPriceRuleId->getValue());
        } catch (CatalogPriceRuleException|DomainConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @When I edit catalog price rule :catalogPriceRuleReference with following details:
     *
     * @param string $catalogPriceRuleReference
     * @param TableNode $tableNode
     */
    public function editCatalogPriceRule(string $catalogPriceRuleReference, TableNode $tableNode): void
    {
        $dataRows = $tableNode->getRowsHash();

        try {
            $command = new EditCatalogPriceRuleCommand((int) $this->getSharedStorage()->get($catalogPriceRuleReference));
            if (isset($dataRows['name'])) {
                $command->setName($dataRows['name']);
            }
            if (isset($dataRows['from'])) {
                $command->setDateTimeFrom($dataRows['from']);
            }
            if (isset($dataRows['to'])) {
                $command->setDateTimeTo($dataRows['to']);
            }

            $this->getCommandBus()->handle($command);
        } catch (CatalogPriceRuleException|DomainConstraintException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get error that catalog price rule date range is invalid
     */
    public function assertLastErrorIsInvalidDateRange(): void
    {
        $this->assertLastErrorIs(
            CatalogPriceRuleConstraintException::class,
            CatalogPriceRuleConstraintException::INVALID_DATE_RANGE
        );
    }

    /**
     * @Then catalog price rule :catalogPriceRuleReference should have following details:
     *
     * @param string $catalogPriceRuleReference
     * @param EditableCatalogPriceRule $expectedItem
     *
     * @see transformCatalogPriceRule
     */
    public function assertCatalogPriceRule(string $catalogPriceRuleReference, EditableCatalogPriceRule $expectedItem): void
    {
        $catalogPriceRuleId = $this->getSharedStorage()->get($catalogPriceRuleReference);
        /** @var EditableCatalogPriceRule $actualItem */
        $actualItem = $this->getQueryBus()->handle(new GetCatalogPriceRuleForEditing($catalogPriceRuleId));
        $propertyAccessor = PropertyAccess::createPropertyAccessor();

        $scalarPropertyNames = ['name', 'shopId', 'currencyId', 'countryId', 'groupId', 'fromQuantity', 'taxIncluded'];

        foreach ($scalarPropertyNames as $propertyName) {
            Assert::assertSame(
                $propertyAccessor->getValue($expectedItem, $propertyName),
                $propertyAccessor->getValue($actualItem, $propertyName),
                sprintf('Unexpected catalogPriceRuleForListing "%s"', $propertyName)
            );
        }

        $decimalProperties = ['price'];
        foreach ($decimalProperties as $decimalPropertyName) {
            /** @var DecimalNumber $expectedDecimal */
            $expectedDecimal = $propertyAccessor->getValue($expectedItem, $decimalPropertyName);
            /** @var DecimalNumber $actualDecimal */
            $actualDecimal = $propertyAccessor->getValue($actualItem, $decimalPropertyName);

            Assert::assertTrue(
                $expectedDecimal->equals($actualDecimal),
                sprintf('Unexpected catalogPriceRuleForListing "%s"', $decimalPropertyName)
            );
        }

        $dateTimeProperties = ['from', 'to'];
        foreach ($dateTimeProperties as $dateTimeProperty) {
            /** @var DateTimeInterface|null $expectedDateTime */
            $expectedDateTime = $propertyAccessor->getValue($expectedItem, $dateTimeProperty);
            /** @var DateTimeInterface|null $actualDateTime */
            $actualDateTime = $propertyAccessor->getValue($actualItem, $dateTimeProperty);
            if ($expectedDateTime === null) {
                Assert::assertSame(
                    $expectedDateTime,
                    $actualDateTime,
                    'Unexpected catalog price rule date time'
                );
                continue;
            }
            Assert::assertSame(
                $expectedDateTime->format(DateTimeUtil::DEFAULT_DATETIME_FORMAT),
                $actualDateTime->format(DateTimeUtil::DEFAULT_DATETIME_FORMAT),
                'Unexpected catalog price rule date time'
            );
        }
    }

    /**
     * @Then I should be able to see following list of catalog price rules with language :langIso with limit :limit offset :offset and total :total and product :productReference:
     *
     * @param string $productReference
     * @param string $langIso
     * @param int $limit
     * @param int $offset
     * @param int $total
     * @param TableNode $expectedList
     *
     * @throws PrestaShopException
     * @throws ProductConstraintException
     *
     * @see transformCatalogPriceRuleList
     */
    public function assertCatalogPriceRuleList(string $productReference, string $langIso, int $limit, int $offset, int $total, TableNode $expectedList): void
    {
        $langId = (int) Language::getIdByIso($langIso);

        /** @var CatalogPriceRuleList $actualList */
        $actualList = $this->getQueryBus()->handle(
            new GetCatalogPriceRuleListForProduct(
                $this->getSharedStorage()->get($productReference),
                $langId,
                $limit,
                $offset
            )
        );

        $propertyAccessor = PropertyAccess::createPropertyAccessor();
        $transformedList = $this->transformCatalogPriceRuleList($expectedList, $langId);
        Assert::assertEquals(
            $total,
            $actualList->getTotalCount(),
            'Unexpected count of catalog price rules for listing'
        );
        $actualCatalogPriceRules = $actualList->getCatalogPriceRules();
        foreach ($transformedList->getCatalogPriceRules() as $key => $expectedItem) {
            if (!isset($actualCatalogPriceRules[$key])) {
                throw new RuntimeException(sprintf('Catalog price rule "%s" not found', $propertyAccessor->getValue($expectedItem, 'catalogPriceRuleName')));
            }
            $actualItem = $actualCatalogPriceRules[$key];

            $scalarPropertyNames = ['catalogPriceRuleName', 'currencyName', 'countryName', 'groupName', 'fromQuantity', 'reductionType', 'shopName'];

            foreach ($scalarPropertyNames as $propertyName) {
                Assert::assertSame(
                    $propertyAccessor->getValue($expectedItem, $propertyName),
                    $propertyAccessor->getValue($actualItem, $propertyName),
                    sprintf('Unexpected catalogPriceRuleForListing "%s"', $propertyName)
                );
            }

            $decimalProperties = ['reduction'];
            foreach ($decimalProperties as $decimalPropertyName) {
                /** @var DecimalNumber $expectedDecimal */
                $expectedDecimal = $propertyAccessor->getValue($expectedItem, $decimalPropertyName);
                /** @var DecimalNumber $actualDecimal */
                $actualDecimal = $propertyAccessor->getValue($actualItem, $decimalPropertyName);

                Assert::assertTrue(
                    $expectedDecimal->equals($actualDecimal),
                    sprintf('Unexpected catalogPriceRuleForListing "%s"', $decimalPropertyName)
                );
            }

            $dateTimeProperties = ['dateStart', 'dateEnd'];
            foreach ($dateTimeProperties as $dateTimeProperty) {
                /** @var DateTimeInterface $expectedDateTime */
                $expectedDateTime = $propertyAccessor->getValue($expectedItem, $dateTimeProperty);
                /** @var DateTimeInterface $actualDateTime */
                $actualDateTime = $propertyAccessor->getValue($actualItem, $dateTimeProperty);

                Assert::assertSame(
                    $expectedDateTime->format(DateTimeUtil::DEFAULT_DATETIME_FORMAT),
                    $actualDateTime->format(DateTimeUtil::DEFAULT_DATETIME_FORMAT),
                    'Unexpected catalog price rule date time'
                );
            }
        }
    }

    /**
     * @Then :productReference should have no catalog price rules with language :langIso
     *
     * @param string $productReference
     * @param string $langIso
     *
     * @throws PrestaShopException
     * @throws ProductConstraintException
     */
    public function assertCatalogPriceRuleListIsEmpty(string $productReference, string $langIso): void
    {
        $langId = (int) Language::getIdByIso($langIso);

        /**
         * Limit doesn't matter but offset should be 0
         *
         * @var CatalogPriceRuleList $actualList
         */
        $actualList = $this->getQueryBus()->handle(
            new GetCatalogPriceRuleListForProduct(
                $this->getSharedStorage()->get($productReference),
                $langId,
                1,
                0
            )
        );

        Assert::assertEquals(
            0,
            $actualList->getTotalCount(),
            'Unexpected count of catalog price rules for listing'
        );
    }

    /**
     * @param TableNode $tableNode
     *
     * @return AddCatalogPriceRuleCommand
     */
    private function createAddCatalogPriceRuleCommand(TableNode $tableNode): AddCatalogPriceRuleCommand
    {
        $dataRows = $tableNode->getRowsHash();
        $addCommand = new AddCatalogPriceRuleCommand(
            $dataRows['name'],
            $this->getStoredId($dataRows, 'currency'),
            $this->getStoredId($dataRows, 'country'),
            $this->getStoredId($dataRows, 'group'),
            (int) $dataRows['from quantity'],
            $dataRows['reduction type'],
            $dataRows['reduction value'],
            $this->getStoredId($dataRows, 'shop'),
            PrimitiveUtils::castStringBooleanIntoBoolean($dataRows['includes tax']),
            (float) $dataRows['price']
        );
        if (!empty($dataRows['from'])) {
            $addCommand->setDateTimeFrom($dataRows['from']);
        }
        if (!empty($dataRows['to'])) {
            $addCommand->setDateTimeTo($dataRows['to']);
        }

        return $addCommand;
    }

    /**
     * @param array $dataRows
     * @param string $fieldId
     *
     * @return int|null
     */
    private function getStoredId(array $dataRows, string $fieldId): ?int
    {
        if (empty($dataRows[$fieldId])) {
            return null;
        }

        if (ctype_digit($dataRows[$fieldId])) {
            return (int) $dataRows[$fieldId];
        }

        if (!$this->getSharedStorage()->exists($dataRows[$fieldId])) {
            throw new RuntimeException(sprintf('Trying to access a non saved id by key %s', $dataRows[$fieldId]));
        }

        return (int) $this->getSharedStorage()->get($dataRows[$fieldId]);
    }

    /**
     * @Transform table:catalog price rule detail,value
     *
     * @param TableNode $tableNode
     *
     * @return EditableCatalogPriceRule
     */
    public function transformCatalogPriceRule(TableNode $tableNode): EditableCatalogPriceRule
    {
        $dataRows = $tableNode->getRowsHash();

        return new EditableCatalogPriceRule(
            new CatalogPriceRuleId(42),
            $dataRows['name'],
            $this->getStoredId($dataRows, 'shop'),
            $this->getStoredId($dataRows, 'currency'),
            $this->getStoredId($dataRows, 'country'),
            $this->getStoredId($dataRows, 'group'),
            (int) $dataRows['from quantity'],
            new DecimalNumber($dataRows['price']),
            new Reduction($dataRows['reduction type'], $dataRows['reduction value']),
            PrimitiveUtils::castStringBooleanIntoBoolean($dataRows['includes tax']),
            !empty($dataRows['from']) ? new DateTime($dataRows['from']) : null,
            !empty($dataRows['to']) ? new DateTime($dataRows['to']) : null
        );
    }

    /**
     * @param TableNode $tableNode
     *
     * @return CatalogPriceRuleList
     */
    public function transformCatalogPriceRuleList(TableNode $tableNode, int $languageId): CatalogPriceRuleList
    {
        $dataRows = $tableNode->getColumnsHash();
        $catalogPriceRules = [];
        foreach ($dataRows as $dataRow) {
            $shop = new Shop($this->getStoredId($dataRow, 'shop'), $languageId);
            $currency = new Currency($this->getStoredId($dataRow, 'currency'), $languageId);
            $country = new Country($this->getStoredId($dataRow, 'country'), $languageId);
            $group = new Group($this->getStoredId($dataRow, 'group'), $languageId);
            $catalogPriceRules[] = new CatalogPriceRuleForListing(
                35,
                $dataRow['name'],
                (int) $dataRow['from quantity'],
                $dataRow['reduction type'],
                new DecimalNumber($dataRow['reduction value']),
                (bool) $dataRow['includes tax'],
                DateTimeUtil::buildNullableDateTime($dataRow['from']),
                DateTimeUtil::buildNullableDateTime($dataRow['to']),
                $shop->name,
                $currency->name,
                $country->name,
                $group->name,
                $currency->iso_code
            );
        }

        return new CatalogPriceRuleList($catalogPriceRules, count($dataRows));
    }

    /**
     * @todo This uses legacy code, should be refactored once we have a CQRS command to get SpecificPriceRule
     *
     * @When I add following conditions to catalog price rule :catalogPriceRuleName:
     *
     * @param string $catalogPriceRuleReference
     * @param TableNode $tableNode
     */
    public function addCatalogPriceRuleConditionGroup(string $catalogPriceRuleReference, TableNode $tableNode): void
    {
        $catalogPriceRuleId = $this->getSharedStorage()->get($catalogPriceRuleReference);

        $catalogPriceRule = new SpecificPriceRule($catalogPriceRuleId);
        $conditions = $tableNode->getColumnsHash();
        foreach ($conditions as $key => $condition) {
            $conditions[$key]['value'] = $this->getSharedStorage()->get($condition['value']);
        }
        $catalogPriceRule->addConditions($conditions);
        $catalogPriceRule->apply();
    }

    /**
     * @When I edit the catalog price rule with id :catalogPriceRuleId setting the name :name
     */
    public function editCatalogPriceRuleById(int $catalogPriceRuleId, string $name): void
    {
        try {
            $command = new EditCatalogPriceRuleCommand($catalogPriceRuleId);
            $command->setName($name);
            $this->getCommandBus()->handle($command);
        } catch (CatalogPriceRuleException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get error that catalog price rule was not found
     */
    public function assertLastErrorIsCatalogPriceRuleNotFound(): void
    {
        $this->assertLastErrorIs(CatalogPriceRuleNotFoundException::class);
    }

    /**
     * A value that is not a stored reference is used as the id, to target a rule that does not exist.
     *
     * @When I bulk delete catalog price rules :catalogPriceRuleReferences
     */
    public function bulkDeleteCatalogPriceRules(string $catalogPriceRuleReferences): void
    {
        $catalogPriceRuleIds = array_map(
            fn (string $reference): int => (int) ($this->getSharedStorage()->exists($reference) ? $this->getSharedStorage()->get($reference) : $reference),
            PrimitiveUtils::castStringArrayIntoArray($catalogPriceRuleReferences)
        );

        try {
            $this->getCommandBus()->handle(new BulkDeleteCatalogPriceRuleCommand($catalogPriceRuleIds));
        } catch (CatalogPriceRuleException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get a bulk error that catalog price rule with id :catalogPriceRuleId was not found
     */
    public function assertLastErrorIsBulkCatalogPriceRuleNotFound(int $catalogPriceRuleId): void
    {
        /** @var BulkCatalogPriceRuleException $bulkException */
        $bulkException = $this->assertLastErrorIs(BulkCatalogPriceRuleException::class, BulkCatalogPriceRuleException::FAILED_BULK_DELETE);
        $exceptions = $bulkException->getExceptions();

        Assert::assertCount(1, $exceptions);
        Assert::assertInstanceOf(CatalogPriceRuleNotFoundException::class, $exceptions[0]);
        Assert::assertStringContainsString(sprintf('"%d"', $catalogPriceRuleId), $exceptions[0]->getMessage());
    }

    /**
     * @Then catalog price rule :catalogPriceRuleReference should not exist
     */
    public function assertCatalogPriceRuleDoesNotExist(string $catalogPriceRuleReference): void
    {
        try {
            $this->getQueryBus()->handle(new GetCatalogPriceRuleForEditing($this->getSharedStorage()->get($catalogPriceRuleReference)));
        } catch (CatalogPriceRuleNotFoundException) {
            return;
        }

        throw new RuntimeException(sprintf('Catalog price rule "%s" still exists', $catalogPriceRuleReference));
    }

    /**
     * @When I list the catalog price rules with language :langIso of the product with id :productId
     */
    public function listCatalogPriceRulesOfProductId(string $langIso, int $productId): void
    {
        try {
            $this->getQueryBus()->handle(new GetCatalogPriceRuleListForProduct($productId, (int) Language::getIdByIso($langIso)));
        } catch (ProductNotFoundException $e) {
            $this->setLastException($e);
        }
    }

    /**
     * @Then I should get error that the product of the catalog price rules was not found
     */
    public function assertLastErrorIsProductOfCatalogPriceRulesNotFound(): void
    {
        $this->assertLastErrorIs(ProductNotFoundException::class);
    }
}
